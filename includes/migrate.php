<?php
declare(strict_types=1);

namespace Gatecraft;

use Throwable;

if (!defined('ABSPATH')) exit;

/*
 * Switching from another events plugin: The Events Calendar (with Event Tickets) and Events Manager. Their events,
 * venues and tickets are read from this site's database, so the other plugin does not need to be active, and become
 * draft Gatecraft events to check and publish. Bookings are not brought over. Each source event is imported once:
 * the option gatecraft_migrated remembers which Gatecraft event it became.
 */

const MIGRATE_SOURCES = ['tec' => 'The Events Calendar', 'em' => 'Events Manager'];
const MIGRATE_BATCH = 200;

add_filter('gatecraft_admin_routes', fn(array $r) => array_merge($r, [['POST', '/admin/events/import-plugin', 'a_migrate_import', 'events']]));

function migrate_table_exists(string $ext): bool
{
    return (bool)qv('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [tbl('ext_' . $ext)]);
}

/** Sources with events on this site: key => [name, events found, events not imported yet]. */
function migrate_sources(): array
{
    $done = (array)get_option('gatecraft_migrated', []);
    $out = [];
    foreach (MIGRATE_SOURCES as $key => $name) {
        try { $ids = $key === 'tec' ? migrate_tec_ids() : migrate_em_ids(); } catch (Throwable $e) { $ids = []; }
        if (!$ids) continue;
        $new = array_filter($ids, fn($id) => !migrate_done($done, $key, (int)$id));
        $out[$key] = ['name' => $name, 'count' => count($ids), 'new' => count($new)];
    }
    return $out;
}

/** True when this source event was imported and its Gatecraft event still exists. */
function migrate_done(array $done, string $key, int $id): bool
{
    $eid = (int)($done[$key . ':' . $id] ?? 0);
    return $eid > 0 && (bool)qv('SELECT 1 FROM {events} WHERE id = ?', [$eid]);
}

function migrate_tec_ids(): array
{
    return array_map('intval', q("SELECT ID FROM {ext_posts} WHERE post_type = 'tribe_events' AND post_status IN ('publish','future','draft','pending','private') ORDER BY ID LIMIT 5000")->fetchAll(Result::COLUMN));
}

function migrate_em_ids(): array
{
    if (!migrate_table_exists('em_events')) return [];
    return array_map('intval', q('SELECT event_id FROM {ext_em_events} WHERE (event_status IS NULL OR event_status >= 0) ORDER BY event_id LIMIT 5000')->fetchAll(Result::COLUMN));
}

/** The meta values of one post, first value per key. */
function migrate_meta(int $postId): array
{
    $m = [];
    foreach (q('SELECT meta_key, meta_value FROM {ext_postmeta} WHERE post_id = ? ORDER BY meta_id', [$postId])->fetchAll() as $r) $m[$r['meta_key']] ??= (string)$r['meta_value'];
    return $m;
}

/** A UTC date and time ("2027-03-10 18:00:00") as the site-time value Gatecraft stores, or null. */
function migrate_from_utc(string $utc): ?string
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2})?$/', trim($utc))) return null;
    $ts = strtotime(trim($utc) . ' UTC');
    return $ts ? ldate('Y-m-d H:i:s', $ts) : null;
}

/** The lowest price written in a cost text ("15", "10 - 20", "Free", "€12,50"), in minor units; 0 when none. */
function migrate_cost(string $cost): int
{
    if (!preg_match('/\d+(?:[.,]\d{1,2})?/', $cost, $m)) return 0;
    return to_minor(str_replace(',', '.', $m[0]));
}

/** One event from The Events Calendar, normalised. */
function migrate_tec_event(int $id): ?array
{
    $p = q1("SELECT ID, post_title, post_content, post_excerpt FROM {ext_posts} WHERE ID = ? AND post_type = 'tribe_events'", [$id]);
    if (!$p) return null;
    $m = migrate_meta($id);
    $tz = (string)($m['_EventTimezone'] ?? '');
    $start = migrate_from_utc((string)($m['_EventStartDateUTC'] ?? '')) ?? dt_in((string)($m['_EventStartDate'] ?? ''), tz_valid($tz) ? $tz : null);
    if (!$start) return null;
    $end = migrate_from_utc((string)($m['_EventEndDateUTC'] ?? '')) ?? dt_in((string)($m['_EventEndDate'] ?? ''), tz_valid($tz) ? $tz : null);
    $venue = null;
    if (!empty($m['_EventVenueID']) && ($v = q1("SELECT ID, post_title FROM {ext_posts} WHERE ID = ? AND post_type = 'tribe_venue'", [(int)$m['_EventVenueID']]))) {
        $vm = migrate_meta((int)$v['ID']);
        $venue = ['name' => (string)$v['post_title'], 'address' => $vm['_VenueAddress'] ?? '', 'city' => $vm['_VenueCity'] ?? '', 'region' => $vm['_VenueStateProvince'] ?? ($vm['_VenueState'] ?? ''),
            'postal_code' => $vm['_VenueZip'] ?? '', 'country' => $vm['_VenueCountry'] ?? ''];
    }
    // Tickets from Event Tickets: Tickets Commerce, RSVP and WooCommerce tickets.
    $tickets = [];
    $rows = q("SELECT p.ID, p.post_title, p.post_type FROM {ext_posts} p JOIN {ext_postmeta} pm ON pm.post_id = p.ID
        WHERE pm.meta_key IN ('_tec_tickets_commerce_event','_tribe_rsvp_for_event','_tribe_wooticket_for_event') AND pm.meta_value = ? AND p.post_status IN ('publish','private') ORDER BY p.menu_order, p.ID", [(string)$id])->fetchAll();
    foreach ($rows as $t) {
        $tm = migrate_meta((int)$t['ID']);
        $cap = (int)($tm['_capacity'] ?? ($tm['_stock'] ?? 0));
        $tickets[] = ['name' => (string)$t['post_title'], 'price' => $t['post_type'] === 'tribe_rsvp_tickets' ? 0 : migrate_cost((string)($tm['_price'] ?? '0')), 'capacity' => $cap > 0 ? $cap : null];
    }
    $cat = (string)qv("SELECT t.name FROM {ext_term_relationships} r JOIN {ext_term_taxonomy} tt ON tt.term_taxonomy_id = r.term_taxonomy_id JOIN {ext_terms} t ON t.term_id = tt.term_id
        WHERE r.object_id = ? AND tt.taxonomy = 'tribe_events_cat' ORDER BY t.name LIMIT 1", [$id]);
    return ['title' => (string)$p['post_title'], 'description' => (string)$p['post_content'], 'summary' => wp_strip_all_tags((string)$p['post_excerpt']),
        'starts_at' => $start, 'ends_at' => $end, 'timezone' => tz_valid($tz) ? $tz : null, 'venue' => $venue, 'tickets' => $tickets,
        'cost' => migrate_cost((string)($m['_EventCost'] ?? '')), 'category' => $cat];
}

/** One event from Events Manager, normalised. */
function migrate_em_event(int $id): ?array
{
    $e = q1('SELECT * FROM {ext_em_events} WHERE event_id = ?', [$id]);
    if (!$e) return null;
    $tz = (string)($e['event_timezone'] ?? '');
    $tzArg = tz_valid($tz) ? $tz : null;
    $time = fn($d, $t) => $d ? dt_in(trim($d . ' ' . substr((string)($t ?: '00:00:00'), 0, 5)), $tzArg) : null;
    $start = $time($e['event_start_date'] ?? null, $e['event_start_time'] ?? null);
    if (!$start) return null;
    $end = $time($e['event_end_date'] ?? null, $e['event_end_time'] ?? null);
    $venue = null;
    if (!empty($e['location_id']) && migrate_table_exists('em_locations') && ($l = q1('SELECT * FROM {ext_em_locations} WHERE location_id = ?', [(int)$e['location_id']]))) {
        $venue = ['name' => (string)$l['location_name'], 'address' => (string)($l['location_address'] ?? ''), 'city' => (string)($l['location_town'] ?? ''),
            'region' => (string)($l['location_state'] ?? ''), 'postal_code' => (string)($l['location_postcode'] ?? ''), 'country' => (string)($l['location_country'] ?? '')];
    }
    $tickets = [];
    if (migrate_table_exists('em_tickets')) {
        foreach (q('SELECT ticket_name, ticket_price, ticket_spaces FROM {ext_em_tickets} WHERE event_id = ? ORDER BY ticket_id', [$id])->fetchAll() as $t) {
            $tickets[] = ['name' => (string)$t['ticket_name'], 'price' => to_minor((string)($t['ticket_price'] ?? '0')), 'capacity' => (int)$t['ticket_spaces'] > 0 ? (int)$t['ticket_spaces'] : null];
        }
    }
    $post = !empty($e['post_id']) ? q1('SELECT post_content, post_excerpt FROM {ext_posts} WHERE ID = ?', [(int)$e['post_id']]) : null;
    return ['title' => (string)$e['event_name'], 'description' => (string)($post['post_content'] ?? ($e['post_content'] ?? '')), 'summary' => wp_strip_all_tags((string)($post['post_excerpt'] ?? '')),
        'starts_at' => $start, 'ends_at' => $end, 'timezone' => $tzArg, 'venue' => $venue, 'tickets' => $tickets, 'cost' => 0, 'category' => '',
        'capacity' => (int)($e['event_spaces'] ?? 0) > 0 ? (int)$e['event_spaces'] : null];
}

/** A Gatecraft venue for an imported one: an existing venue with the same name and city, else a new one. */
function migrate_venue(?array $v): ?int
{
    if (!$v || trim($v['name']) === '') return null;
    $name = mb_substr(trim(wp_strip_all_tags($v['name'])), 0, 190);
    $city = mb_substr(trim(wp_strip_all_tags((string)$v['city'])), 0, 120);
    $id = (int)qv('SELECT id FROM {venues} WHERE name = ? AND COALESCE(city, ?) = ? LIMIT 1', [$name, '', $city]);
    if ($id) return $id;
    $row = ['name' => $name, 'city' => $city ?: null, 'created_at' => now(), 'updated_at' => now()];
    foreach (['address' => 255, 'region' => 120, 'postal_code' => 20, 'country' => 80] as $k => $len) $row[$k] = mb_substr(trim(wp_strip_all_tags((string)($v[$k] ?? ''))), 0, $len) ?: null;
    [$vid] = eventpack_insert('venues', $row);
    return $vid ?: null;
}

/** Make one draft Gatecraft event from a normalised source event. Returns its id. */
function migrate_make(array $s): int
{
    $title = mb_substr(trim(wp_strip_all_tags($s['title'])) ?: 'Imported event', 0, 190);
    $tickets = $s['tickets'] ?: [['name' => 'General admission', 'price' => (int)$s['cost'], 'capacity' => null]];
    $capacity = (int)($s['capacity'] ?? 0) ?: (array_sum(array_map(fn($t) => (int)($t['capacity'] ?? 0), $tickets)) ?: null);
    return (int)tx(function () use ($s, $title, $tickets, $capacity) {
        [$eid] = eventpack_insert('events', [
            'title' => $title, 'slug' => eventpack_unique_slug(slugify($title) ?: 'event'), 'summary' => mb_substr(trim((string)$s['summary']), 0, 300) ?: null,
            'category' => mb_substr(trim((string)$s['category']), 0, 60) ?: null, 'description' => rich_clean((string)$s['description']),
            'venue_id' => migrate_venue($s['venue']), 'capacity' => $capacity, 'starts_at' => $s['starts_at'], 'ends_at' => $s['ends_at'] && $s['ends_at'] >= $s['starts_at'] ? $s['ends_at'] : null,
            'timezone' => $s['timezone'], 'currency' => site_currency(), 'status' => 'draft', 'visibility' => 'public', 'created_by' => get_current_user_id() ?: null, 'created_at' => now(), 'updated_at' => now(),
        ]);
        if (!$eid) throw new UserError('An event could not be created.');
        foreach (array_values($tickets) as $i => $t) {
            q('INSERT INTO {ticket_categories} (event_id, name, capacity, min_per_order, is_active, sort_order) VALUES (?,?,?,?,?,?)',
                [$eid, mb_substr(trim(wp_strip_all_tags($t['name'])) ?: 'Ticket', 0, 120), (int)($t['capacity'] ?? 0) ?: ($capacity ?: 100), 1, 1, $i]);
            set_category_price((int)db_insert_id(), max(0, (int)$t['price']));
        }
        return $eid;
    });
}

/** Import up to MIGRATE_BATCH events of one source that were not imported before. Returns [imported, skipped]. */
function migrate_import(string $key): array
{
    if (!isset(MIGRATE_SOURCES[$key])) throw new UserError('Choose a plugin to import from.');
    // One import at a time, and each event remembered as soon as it is made, so a double click or an error part way
    // through never imports an event twice.
    if ((int)qv('SELECT GET_LOCK(?, 0)', ['gatecraft_migrate']) !== 1) throw new UserError('An import is already running. Wait a moment and reload.');
    try { return migrate_import_locked($key); } finally { qv('SELECT RELEASE_LOCK(?)', ['gatecraft_migrate']); }
}

function migrate_import_locked(string $key): array
{
    $done = (array)get_option('gatecraft_migrated', []);
    $made = 0; $skipped = 0;
    foreach ($key === 'tec' ? migrate_tec_ids() : migrate_em_ids() as $id) {
        if ($made >= MIGRATE_BATCH) break;
        if (migrate_done($done, $key, $id)) continue;
        $s = $key === 'tec' ? migrate_tec_event($id) : migrate_em_event($id);
        if (!$s) { $skipped++; continue; }
        $done[$key . ':' . $id] = migrate_make($s);
        update_option('gatecraft_migrated', $done, false);
        $made++;
    }
    return [$made, $skipped];
}

function a_migrate_import(): void
{
    $key = post('source');
    set_back('/admin/events/import');
    [$made, $skipped] = migrate_import($key);
    audit('event.migrate', null, null, ['source' => $key, 'events' => $made, 'skipped' => $skipped]);
    flash('success', $made ? 'Imported ' . plural($made, 'event') . ' from ' . MIGRATE_SOURCES[$key] . ' as drafts. Check each one, then publish it.' . ($skipped ? ' ' . plural($skipped, 'event') . ' had no start date and were left out.' : '')
        : 'Nothing new to import from ' . MIGRATE_SOURCES[$key] . '.');
    back_to('/admin/events?status=draft');
}
