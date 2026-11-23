<?php
declare(strict_types=1);

namespace Gatecraft;

use WP_User, WP_Error, WP_Session_Tokens, WP_CLI, RuntimeException, Throwable, Exception, DateTime, DateTimeImmutable, ZipArchive;

if (!defined('ABSPATH')) exit;

// Stock is "held" by paid orders and by unexpired orders awaiting approval or payment.
const HELD_SQL = "(o.status = 'paid' OR (o.status IN ('awaiting_approval','pending_payment') AND o.expires_at > ?))";

/** Held quantities for an event: ['cat' => [id => n], 'tier' => [id => n], 'total' => n]. */
function held_counts(int $eventId): array
{
    $rows = q("SELECT oi.category_id, oi.tier_id, SUM(oi.qty) AS n, SUM(CASE WHEN o.payment_method = 'imported' THEN 0 ELSE oi.qty END) AS live
               FROM {order_items} oi JOIN {orders} o ON o.id = oi.order_id
               WHERE o.event_id = ? AND " . HELD_SQL . " GROUP BY oi.category_id, oi.tier_id", [$eventId, now()])->fetchAll();
    $out = ['cat' => [], 'tier' => [], 'total' => 0];
    foreach ($rows as $r) {
        $out['cat'][$r['category_id']] = ($out['cat'][$r['category_id']] ?? 0) + (int)$r['n'];
        $out['tier'][$r['tier_id']] = ($out['tier'][$r['tier_id']] ?? 0) + (int)$r['n'];
        // Imported bookings sit in their own switched-off categories, whose capacity grew to fit them, and never take places
        // from the event or venue limit.
        $out['total'] += (int)$r['live'];
    }
    return $out;
}

/** Hard cap for an event: event capacity, venue capacity, whichever is lower. Null means no cap beyond categories. */
function event_cap(array $event): ?int
{
    $caps = [];
    if ($event['capacity'] !== null && (int)$event['capacity'] > 0) $caps[] = (int)$event['capacity'];
    if (!empty($event['venue_id'])) {
        $vc = (int)qv('SELECT capacity FROM {venues} WHERE id = ?', [$event['venue_id']]);
        if ($vc > 0) $caps[] = $vc;
    }
    return $caps ? min($caps) : null;
}

function categories_with_tiers(int $eventId, bool $activeOnly = false): array
{
    $cats = q('SELECT * FROM {ticket_categories} WHERE event_id = ?' . ($activeOnly ? ' AND is_active = 1' : '') . ' ORDER BY sort_order, id', [$eventId])->fetchAll();
    if (!$cats) return [];
    $ids = array_column($cats, 'id');
    $in = implode(',', array_fill(0, count($ids), '?'));
    $tiers = q("SELECT * FROM {ticket_tiers} WHERE category_id IN ($in) ORDER BY sort_order, id", $ids)->fetchAll();
    $by = [];
    foreach ($tiers as $t) $by[$t['category_id']][] = $t;
    foreach ($cats as &$c) $c['tiers'] = $by[$c['id']] ?? [];
    unset($c);
    // Buyers see ticket category names in their language (see event_texts_apply()). Staff screens keep the names as entered.
    if ($activeOnly) $cats = category_localise($cats);
    return $cats;
}

/**
 * What is on sale right now, per category. Each category gets:
 * state (on_sale, sold_out, upcoming, ended, unavailable), tier (the active tier), available, next_tier.
 */
function event_offer(array $event, ?array $held = null): array
{
    $held ??= held_counts((int)$event['id']);
    $cap = event_cap($event);
    $eventLeft = $cap === null ? PHP_INT_MAX : max(0, $cap - $held['total']);
    $n = now();
    $out = [];
    foreach (categories_with_tiers((int)$event['id'], true) as $c) {
        $catLeft = max(0, (int)$c['capacity'] - ($held['cat'][$c['id']] ?? 0));
        $c['state'] = 'unavailable';
        $c['tier'] = null;
        $c['next_tier'] = null;
        $c['available'] = 0;
        $anyFuture = false;
        foreach ($c['tiers'] as $t) {
            if (!$t['is_active']) continue;
            $tierLeft = $t['quantity'] === null ? PHP_INT_MAX : max(0, (int)$t['quantity'] - ($held['tier'][$t['id']] ?? 0));
            if ($t['sale_end'] !== null && $t['sale_end'] < $n) continue;
            if ($tierLeft <= 0) continue;
            if ($t['sale_start'] !== null && $t['sale_start'] > $n) {
                $anyFuture = true;
                $c['next_tier'] ??= $t;
                continue;
            }
            $c['tier'] = $t;
            $c['available'] = min($catLeft, $tierLeft, $eventLeft);
            break;
        }
        if ($c['tier'] && $c['available'] > 0) $c['state'] = 'on_sale';
        elseif ($c['tier'] || $catLeft <= 0 || $eventLeft <= 0) $c['state'] = 'sold_out';
        elseif ($anyFuture) $c['state'] = 'upcoming';
        elseif ($c['tiers']) $c['state'] = 'ended';
        $out[] = $c;
    }
    return $out;
}

/** Lowest current price for listing cards. */
function event_from_price(array $offer): ?int
{
    $prices = [];
    foreach ($offer as $c) if ($c['state'] === 'on_sale') $prices[] = (int)$c['tier']['price'];
    return $prices ? min($prices) : null;
}

/** An event with its venue. $localise swaps in the text of the language shown (event_localise()); staff screens pass false. */
function event_with_venue(int $id, bool $localise = true): ?array
{
    $ev = q1('SELECT e.*, v.name AS venue_name, v.address AS venue_address, v.city AS venue_city, v.country AS venue_country,
               v.map_url AS venue_map, v.accessibility AS venue_accessibility, v.transport AS venue_transport, v.postal_code AS venue_postal
               FROM {events} e LEFT JOIN {venues} v ON v.id = e.venue_id WHERE e.id = ?', [$id]);
    return $ev && $localise ? event_localise($ev) : $ev;
}

/*
 * Event text in other languages (ported from the Business Edition). An event's own fields are written in its language
 * (event_base_language()). Gatecraft Pro lets the organiser enter the title, summary, category label, description and
 * terms, and each ticket category's name and description, in the other languages switched on. They are stored here
 * (tables event_texts and category_texts) and shown by the free plugin, so they keep showing when Pro is switched off.
 * Anything left empty shows the event's own text.
 */

/** Fields of an event that can be stored in other languages, with their longest length (the same as the event form). */
const EVENT_TEXT_FIELDS = ['title' => 190, 'summary' => 300, 'category' => 60, 'description' => 100000, 'terms' => 5000];

/** The language an event's own fields are written in. */
function event_base_language(array $ev): string
{
    return language_valid($ev['language'] ?? null) ? (string)$ev['language'] : language_default();
}

/** Stored texts apply on public pages and in emails built in a buyer's language. Staff screens show the text as entered. */
function event_texts_apply(): bool
{
    return !is_admin() || language_force() !== null;
}

function &event_texts_cache(): array
{
    static $cache = [];
    return $cache;
}

/** The stored texts of one event: [language => [field => value]]. */
function event_texts(int $id): array
{
    $cache = &event_texts_cache();
    if (!isset($cache[$id])) event_texts_prefetch([$id]);
    return $cache[$id] ?? [];
}

/** Read the texts of several events at once, for listings. */
function event_texts_prefetch(array $ids): void
{
    $cache = &event_texts_cache();
    $ids = array_values(array_diff(array_unique(array_map('intval', $ids)), array_keys($cache)));
    if (!$ids) return;
    foreach ($ids as $id) $cache[$id] = [];
    if (count(languages_enabled()) < 2) return;
    try {
        $rows = q('SELECT event_id, language, field, value FROM {event_texts} WHERE event_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids)->fetchAll();
    } catch (\Throwable $e) {
        return; // before the upgrade that adds the table
    }
    foreach ($rows as $r) if (isset(EVENT_TEXT_FIELDS[$r['field']])) $cache[(int)$r['event_id']][(string)$r['language']][(string)$r['field']] = (string)$r['value'];
}

/** Forget cached texts, after they were saved. */
function event_texts_forget(int $id): void
{
    $cache = &event_texts_cache();
    unset($cache[$id]);
}

/**
 * An event row with its fields in language $lang (default: the language shown, where stored texts apply). Fields with no
 * text in that language keep the event's own. The description is cleaned again like the main one when it is shown.
 */
function event_localise(array $ev, ?string $lang = null): array
{
    if (empty($ev['id']) || count(languages_enabled()) < 2) return $ev;
    if ($lang === null) {
        if (!event_texts_apply()) return $ev;
        $lang = current_language();
    }
    if (!language_valid($lang) || $lang === event_base_language($ev)) return $ev;
    foreach (event_texts((int)$ev['id'])[$lang] ?? [] as $f => $v) {
        if (array_key_exists($f, $ev) && trim(wp_strip_all_tags($v)) !== '') $ev[$f] = $f === 'description' ? rich_clean($v) : $v;
    }
    return $ev;
}

/** Event rows for a listing, each in the language shown. */
function events_localise(array $rows): array
{
    if (count(languages_enabled()) < 2 || !event_texts_apply()) return $rows;
    event_texts_prefetch(array_column($rows, 'id'));
    return array_map(fn($ev) => event_localise($ev), $rows);
}

/**
 * A booking row (get_order()) with the event title in the booking's language, so its emails, tickets and pages show the
 * title the buyer booked in. Needs event_id, event_title and event_language.
 */
function order_localise(array $o): array
{
    $lang = language_valid($o['language'] ?? null) ? (string)$o['language'] : null;
    if ($lang === null && !event_texts_apply()) return $o;
    $o['event_title'] = event_localise(['id' => $o['event_id'], 'language' => $o['event_language'] ?? null, 'title' => $o['event_title']], $lang ?? current_language())['title'];
    return $o;
}

/**
 * Ticket category names and descriptions in language $lang (default: the language shown), keyed by category id. Empty
 * when that is the event's own language or nothing was entered for it.
 */
function category_texts_for(array $ids, ?string $lang = null): array
{
    $ids = array_values(array_unique(array_map('intval', $ids)));
    if (!$ids || count(languages_enabled()) < 2) return [];
    if ($lang === null) {
        if (!event_texts_apply()) return [];
        $lang = current_language();
    }
    if (!language_valid($lang)) return [];
    try {
        $rows = q('SELECT ct.category_id, ct.name, ct.description, e.language FROM {category_texts} ct JOIN {ticket_categories} c ON c.id = ct.category_id
                   JOIN {events} e ON e.id = c.event_id WHERE ct.language = ? AND ct.category_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', array_merge([$lang], $ids))->fetchAll();
    } catch (\Throwable $e) {
        return [];
    }
    $out = [];
    foreach ($rows as $r) {
        if (event_base_language(['language' => $r['language']]) === $lang) continue;
        $out[(int)$r['category_id']] = ['name' => trim((string)$r['name']), 'description' => trim((string)$r['description'])];
    }
    return $out;
}

/** Rows with id (a category) or category_id and category_name (an item or ticket), with the names in the language shown. */
function category_localise(array $rows): array
{
    if (!$rows) return $rows;
    $key = isset($rows[0]['category_id']) ? 'category_id' : 'id';
    $tr = category_texts_for(array_column($rows, $key));
    if (!$tr) return $rows;
    foreach ($rows as &$r) {
        $t = $tr[(int)$r[$key]] ?? null;
        if (!$t) continue;
        if ($key === 'id') { $r['name'] = $t['name'] ?: $r['name']; $r['description'] = $t['description'] ?: $r['description']; }
        else $r['category_name'] = $t['name'] ?: $r['category_name'];
    }
    unset($r);
    return $rows;
}

function venue_line(array $ev): string
{
    return implode(', ', array_filter([$ev['venue_name'] ?? '', $ev['venue_city'] ?? '']));
}

/**
 * An event moved to another currency before its first booking: keep the prices people typed (3000 stays 3000)
 * when the two currencies use a different number of decimals, and move the event's fixed discounts with it.
 */
function event_currency_rescale(int $eventId, string $from, string $to): void
{
    $diff = currency_decimals($to) - currency_decimals($from);
    if ($diff !== 0) {
        $f = 10 ** abs($diff); // 100 at most: no currency here has more than two decimals
        $op = $diff > 0 ? "LEAST(2000000000, price * $f)" : "ROUND(price / $f)";
        q("UPDATE {ticket_tiers} t JOIN {ticket_categories} c ON c.id = t.category_id SET t.price = $op WHERE c.event_id = ?", [$eventId]);
        $opv = str_replace('price', 'value', $op);
        q("UPDATE {discounts} SET value = $opv WHERE event_id = ? AND type = 'fixed'", [$eventId]);
    }
    q("UPDATE {discounts} SET currency = ? WHERE event_id = ? AND type = 'fixed'", [$to, $eventId]);
    flash('info', 'The event currency changed. Check the ticket prices and discounts.');
}

/**
 * One price per category. Internally the price lives on the category's first tier, which is always on, has no
 * quantity limit and no sale dates. Any older extra tiers are switched off (kept for past orders).
 */
function set_category_price(int $categoryId, int $price): void
{
    $first = qv('SELECT id FROM {ticket_tiers} WHERE category_id = ? ORDER BY sort_order, id LIMIT 1', [$categoryId]);
    if ($first) {
        q('UPDATE {ticket_tiers} SET price = ?, quantity = NULL, sale_start = NULL, sale_end = NULL, is_active = 1 WHERE id = ?', [$price, $first]);
        q('UPDATE {ticket_tiers} SET is_active = 0 WHERE category_id = ? AND id <> ?', [$categoryId, $first]);
    } else {
        q('INSERT INTO {ticket_tiers} (category_id, name, price, quantity, is_active, sort_order) VALUES (?,?,?,NULL,1,0)', [$categoryId, 'Standard', $price]);
    }
}
