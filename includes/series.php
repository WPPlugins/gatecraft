<?php
declare(strict_types=1);

namespace Gatecraft;

use WP_User, WP_Error, WP_Session_Tokens, WP_CLI, RuntimeException, Throwable, Exception, DateTime, DateTimeImmutable, ZipArchive;

if (!defined('ABSPATH')) exit;

/*
 * Repeating events.
 *
 * An event becomes the pattern for a series: every date in the series is a full event of its own (a copy made with
 * event_clone()), so each one has its own capacity, bookings, check-in and report, and can be changed on its own.
 * The Repeat tab creates dates from a schedule (daily, weekly on chosen days, monthly on a date or on a weekday such
 * as "the second Friday", or a list of dates), with dates to skip and dates to add, and later applies changes made
 * on one date to the others. Event pages show the other dates of the series so visitors can pick one.
 */

const SERIES_MAX = 100;
const SERIES_FREQ = ['weekly' => 'Every week', 'daily' => 'Every day', 'monthly_date' => 'Every month, on the same date', 'monthly_weekday' => 'Every month, on a weekday (for example the second Friday)', 'dates' => 'Only on the dates I list'];
const SERIES_APPLY = ['details' => 'Details: summary, description, category label, terms, visibility, venue, payment methods and details, booking limit, email note',
    'title' => 'Title', 'times' => 'Time of day, length and doors time (each date keeps its own day)', 'design' => 'Page design and cover image',
    'prices' => 'Ticket prices (matched by category and price name)', 'capacity' => 'Capacities of the event and its ticket categories'];

add_filter('gatecraft_admin_routes', fn(array $r) => array_merge($r, [
    ['POST', '/admin/events/{id}/repeat', 'a_series_create', 'events'],
    ['POST', '/admin/events/{id}/series-apply', 'a_series_apply', 'events'],
    ['POST', '/admin/events/{id}/series-publish', 'a_series_publish', 'events'],
    ['POST', '/admin/events/{id}/series-clean', 'a_series_clean', 'events'],
    ['POST', '/admin/events/{id}/series-leave', 'a_series_leave', 'events'],
]));

add_filter('gatecraft_event_tabs', fn(array $tabs) => $tabs + ['repeat' => ['Repeat', '/repeat']]);

add_action('gatecraft_event_tab_repeat', function (int $id) {
    $ev = admin_event($id);
    $rule = series_rule_from(get_all(), $ev);
    $preview = null; $error = null;
    if (get_str('preview') !== '') {
        try { $preview = series_dates($rule, $ev); } catch (UserError $e) { $error = $e->getMessage(); }
    }
    $dates = $ev['series_id'] ? q("SELECT e.*, (SELECT COUNT(*) FROM {tickets} tk JOIN {orders} o ON o.id = tk.order_id WHERE o.event_id = e.id AND o.status = 'paid' AND tk.status = 'valid') AS sold
        FROM {events} e WHERE e.series_id = ? ORDER BY e.starts_at, e.id", [$ev['series_id']])->fetchAll() : [];
    render('admin/event_repeat', ['ev' => $ev, 'nav' => 'events', 'tab' => 'repeat', 'title' => $ev['title'], 'rule' => $rule, 'preview' => $preview, 'error' => $error, 'dates' => $dates]);
});

add_action('gatecraft_slot_event_dates', function (array $ctx) {
    $ev = $ctx['ev'];
    if (empty($ev['series_id'])) return;
    $others = q("SELECT id, slug, title, starts_at FROM {events} WHERE series_id = ? AND status = 'published' AND visibility = 'public' AND starts_at > ? ORDER BY starts_at LIMIT 13",
        [$ev['series_id'], now()])->fetchAll();
    if (count($others) < 2 && !(count($others) === 1 && (int)$others[0]['id'] !== (int)$ev['id'])) return;
    include_template('public/partials/event_dates', ['ev' => $ev, 'others' => $others]);
});

/** A clean rule from form input, with defaults taken from the pattern event. */
function series_rule_from(array $in, array $ev): array
{
    $start = lstrtotime($ev['starts_at']);
    // The rule is in the event's own time zone (its weekday, date and time there), not the site's.
    $loc = fn(string $f, int $ts) => event_local(ldate('Y-m-d H:i:s', $ts), $ev, $f);
    $list = fn($v) => array_values(array_unique(array_filter(array_map('trim', preg_split('/[\s,]+/', is_array($v) ? implode(' ', $v) : (string)$v) ?: []), fn($d) => $d !== '')));
    $r = [
        'freq' => isset(SERIES_FREQ[$in['freq'] ?? '']) ? $in['freq'] : 'weekly',
        'interval' => max(1, min(12, (int)($in['interval'] ?? 1))),
        'weekdays' => array_values(array_unique(array_filter(array_map('intval', (array)($in['weekdays'] ?? [])), fn($d) => $d >= 1 && $d <= 7))),
        'nth' => in_array((int)($in['nth'] ?? 0), [1, 2, 3, 4, -1], true) ? (int)$in['nth'] : max(1, min(4, intdiv((int)$loc('j', $start) - 1, 7) + 1)),
        'weekday' => max(1, min(7, (int)($in['weekday'] ?? $loc('N', $start)))),
        'from' => date_in((string)($in['from'] ?? '')) ?: $loc('Y-m-d', $start + 86400),
        'time' => preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string)($in['time'] ?? '')) ? $in['time'] : $loc('H:i', $start),
        'end' => ($in['end'] ?? '') === 'until' ? 'until' : 'count',
        'count' => max(1, min(SERIES_MAX, (int)($in['count'] ?? 8))),
        'until' => date_in((string)($in['until'] ?? '')) ?: ldate('Y-m-d', $start + 90 * 86400),
        'skip' => array_values(array_filter($list($in['skip'] ?? ''), fn($d) => date_in($d) !== '')),
        'extra' => array_values(array_filter($list($in['extra'] ?? ''), fn($d) => date_in($d) !== '')),
        'title' => ($in['title_mode'] ?? '') === 'date' ? 'date' : 'same',
        'status' => ($in['status'] ?? '') === 'published' ? 'published' : 'draft',
        'copy' => [],
    ];
    if (!$r['weekdays']) $r['weekdays'] = [(int)ldate('N', $start)];
    $hasCopy = false;
    foreach (array_keys(EVENT_COPY_PARTS) as $k) if (array_key_exists('copy_' . $k, $in)) $hasCopy = true;
    foreach (event_copy_defaults() as $k => $def) $r['copy'][$k] = $hasCopy ? !empty($in['copy_' . $k]) : $def;
    return $r;
}

/**
 * The start times a rule produces, as 'Y-m-d H:i:s', oldest first. Leaves out the pattern's own date and dates the
 * series already has at the same time. Throws UserError when the rule produces nothing.
 */
function series_dates(array $r, array $ev): array
{
    $from = lstrtotime($r['from'] . ' 00:00:00');
    $limit = $r['end'] === 'until' ? lstrtotime($r['until'] . ' 23:59:59') : lstrtotime('+3 years', $from);
    if ($r['end'] === 'until' && $limit < $from) throw new UserError('The end date is before the first date.');
    $limit = min($limit, lstrtotime('+5 years'));
    $want = $r['end'] === 'count' ? $r['count'] : SERIES_MAX;
    $skip = array_flip($r['skip']);
    $days = [];
    $add = function (string $ymd) use (&$days, $skip) { if (!isset($skip[$ymd])) $days[$ymd] = true; };

    if ($r['freq'] === 'daily' || $r['freq'] === 'weekly') {
        $mondayFrom = $from - ((int)ldate('N', $from) - 1) * 86400;
        for ($i = 0, $ts = $from; $ts <= $limit && count($days) < $want && $i < 2000; $i++, $ts = lstrtotime(ldate('Y-m-d', $ts) . ' +1 day')) {
            $dayIndex = (int)round(($ts - $from) / 86400);
            if ($r['freq'] === 'daily') { if ($dayIndex % $r['interval'] === 0) $add(ldate('Y-m-d', $ts)); continue; }
            $week = intdiv((int)round(($ts - $mondayFrom) / 86400), 7);
            if ($week % $r['interval'] === 0 && in_array((int)ldate('N', $ts), $r['weekdays'], true)) $add(ldate('Y-m-d', $ts));
        }
    } elseif ($r['freq'] === 'monthly_date' || $r['freq'] === 'monthly_weekday') {
        $dom = (int)ldate('j', $from);
        $y = (int)ldate('Y', $from); $m = (int)ldate('n', $from);
        for ($i = 0; $i < 120 && count($days) < $want; $i += $r['interval']) {
            $mm = $m + $i; $yy = $y + intdiv($mm - 1, 12); $mm = ($mm - 1) % 12 + 1;
            $dim = (int)ldate('t', lstrtotime(sprintf('%04d-%02d-01 12:00:00', $yy, $mm)));
            if ($r['freq'] === 'monthly_date') {
                $d = min($dom, $dim);
            } else {
                $first = (int)ldate('N', lstrtotime(sprintf('%04d-%02d-01 12:00:00', $yy, $mm)));
                $firstMatch = 1 + (($r['weekday'] - $first + 7) % 7);
                if ($r['nth'] === -1) { $d = $firstMatch; while ($d + 7 <= $dim) $d += 7; }
                else { $d = $firstMatch + 7 * ($r['nth'] - 1); if ($d > $dim) continue; }
            }
            $ymd = sprintf('%04d-%02d-%02d', $yy, $mm, $d);
            $ts = lstrtotime($ymd . ' 12:00:00');
            if ($ts < $from) continue;
            if ($ts > $limit) break;
            $add($ymd);
        }
    }
    $out = [];
    // Each date at the rule's time in the event's time zone, stored in the site's (dt_in()); a time that does not exist on a
    // clock-change night is skipped.
    foreach (array_merge(array_keys($days), $r['extra']) as $ymd) if (($at = dt_in($ymd . ' ' . $r['time'], $ev)) !== null) $out[] = $at;
    $taken = [$ev['starts_at'] => true];
    if (!empty($ev['series_id'])) foreach (q('SELECT starts_at FROM {events} WHERE series_id = ?', [$ev['series_id']])->fetchAll(Result::COLUMN) as $s) $taken[$s] = true;
    $out = array_values(array_unique(array_filter($out, fn($d) => !isset($taken[$d]) && lstrtotime($d) > time())));
    sort($out);
    $out = array_slice($out, 0, SERIES_MAX);
    if (!$out) throw new UserError('This schedule gives no new dates in the future. Check the first date, the days and the end.');
    return $out;
}

function series_title(array $ev, string $mode, string $startsAt): string
{
    if ($mode !== 'date') return $ev['title'];
    $base = $ev['series_id'] ? (string)(qv('SELECT name FROM {event_series} WHERE id = ?', [$ev['series_id']]) ?: $ev['title']) : $ev['title'];
    return mb_substr($base . ': ' . fmt_date($startsAt), 0, 190);
}

function a_series_create(int $id): void
{
    $ev = admin_event($id);
    set_back("/admin/events/$id/repeat");
    $in = post_json('rule');
    if (!is_array($in)) fail('The schedule was not received. Preview it again.');
    $in['title_mode'] = $in['title'] ?? 'same';
    foreach ((array)($in['copy'] ?? []) as $k => $v) $in['copy_' . $k] = $v ? 1 : 0;
    $rule = series_rule_from($in, $ev);
    $dates = series_dates($rule, $ev);
    $userId = (int)current_user()['id'];
    $made = tx(function () use ($ev, $rule, $dates, $userId) {
        $seriesId = (int)($ev['series_id'] ?? 0);
        if (!$seriesId) {
            q('INSERT INTO {event_series} (name, rule, created_by, created_at) VALUES (?,?,?,?)', [$ev['title'], wp_json_encode($rule), $userId, now()]);
            $seriesId = (int)db_insert_id();
            q('UPDATE {events} SET series_id = ? WHERE id = ?', [$seriesId, $ev['id']]);
            $ev['series_id'] = $seriesId;
        } else {
            q('UPDATE {event_series} SET rule = ? WHERE id = ?', [wp_json_encode($rule), $seriesId]);
        }
        $n = 0; $notes = [];
        foreach ($dates as $d) {
            $slug = substr(event_slug_base($ev['slug']), 0, 100) . '-' . ldate('Y-m-d', lstrtotime($d)); // never reuse an unlisted event's private part
            $r = event_clone((int)$ev['id'], ['starts_at' => $d, 'title' => series_title($ev, $rule['title'], $d), 'slug' => $slug, 'status' => $rule['status'],
                'series_id' => $seriesId, 'user_id' => $userId, 'copy' => $rule['copy']]);
            $notes = $r['notes'];
            $n++;
        }
        return ['n' => $n, 'notes' => $notes];
    });
    audit('series.create', 'event', $id, ['dates' => $made['n'], 'freq' => $rule['freq']]);
    flash('success', plural($made['n'], 'date') . ' added to this series as ' . ($rule['status'] === 'published' ? 'published events.' : 'drafts. Publish them below when they are ready.') . ($made['notes'] ? ' ' . implode(' ', $made['notes']) : ''));
    redirect("/admin/events/$id/repeat");
}

/** Other events of the series that changes go to: later dates, or all, never cancelled or archived ones. */
function series_targets(array $ev, string $scope): array
{
    if (empty($ev['series_id'])) fail('This event is not part of a series.');
    $sql = "SELECT * FROM {events} WHERE series_id = ? AND id <> ? AND status IN ('draft','published')" . ($scope === 'all' ? '' : ' AND starts_at > ?') . ' ORDER BY starts_at';
    return q($sql, $scope === 'all' ? [$ev['series_id'], $ev['id']] : [$ev['series_id'], $ev['id'], $ev['starts_at']])->fetchAll();
}

function a_series_apply(int $id): void
{
    $ev = admin_event($id);
    set_back("/admin/events/$id/repeat");
    $parts = array_values(array_filter(array_keys(SERIES_APPLY), fn($k) => post_bool('apply_' . $k)));
    if (!$parts) fail('Choose what to apply.');
    $targets = series_targets($ev, post('scope') === 'all' ? 'all' : 'later');
    if (!$targets) fail('There are no other dates to change.');
    $src = q1('SELECT * FROM {events} WHERE id = ?', [$id]);
    $srcCats = categories_with_tiers($id);
    $skipped = [];
    tx(function () use ($src, $srcCats, $targets, $parts, &$skipped) {
        foreach ($targets as $t) {
            $set = [];
            if (in_array('details', $parts, true)) foreach (['summary', 'category', 'description', 'terms', 'visibility', 'venue_id', 'payment_methods', 'payment_details', 'max_per_order', 'email_note', 'language', 'hero_overlay', 'bot_check'] as $k) $set[$k] = $src[$k];
            if (in_array('title', $parts, true)) $set['title'] = $src['title'];
            if (in_array('times', $parts, true)) {
                // The source's time of day on the target's date, both in the event's time zone.
                $day = event_local($t['starts_at'], $t, 'Y-m-d');
                $set['starts_at'] = dt_in($day . ' ' . event_local($src['starts_at'], $src, 'H:i'), $src) ?? $t['starts_at'];
                $s0 = lstrtotime($src['starts_at']); $s1 = lstrtotime($set['starts_at']);
                $set['ends_at'] = $src['ends_at'] ? ldate('Y-m-d H:i:s', $s1 + lstrtotime($src['ends_at']) - $s0) : null;
                $set['doors_at'] = $src['doors_at'] ? ldate('Y-m-d H:i:s', $s1 + lstrtotime($src['doors_at']) - $s0) : null;
                if ($set['starts_at'] !== $t['starts_at']) $set['reminder_sent_at'] = null;
            }
            if (in_array('design', $parts, true)) {
                $set['design'] = $src['design'];
                if ($src['cover_image'] !== $t['cover_image']) { $old = $t['cover_image']; $set['cover_image'] = copy_upload($src['cover_image']); if ($old) delete_upload($old); }
            }
            if (in_array('capacity', $parts, true)) $set['capacity'] = $src['capacity'];
            if ($set) {
                $set['updated_at'] = now();
                q('UPDATE {events} SET ' . implode(', ', array_map(fn($k) => "`$k` = ?", array_keys($set))) . ' WHERE id = ?', array_merge(array_values($set), [$t['id']]));
            }
            if (in_array('prices', $parts, true) || in_array('capacity', $parts, true)) {
                $held = held_counts((int)$t['id']);
                foreach ($srcCats as $sc) {
                    $tc = q1('SELECT * FROM {ticket_categories} WHERE event_id = ? AND name = ?', [$t['id'], $sc['name']]);
                    if (!$tc) { $skipped[$sc['name']] = true; continue; }
                    if (in_array('capacity', $parts, true)) q('UPDATE {ticket_categories} SET capacity = GREATEST(?, ?) WHERE id = ?', [(int)$sc['capacity'], (int)($held['cat'][$tc['id']] ?? 0), $tc['id']]);
                    // Prices only copy between dates that sell in the same currency.
                    if (in_array('prices', $parts, true) && event_currency($t) === event_currency($src)) foreach ($sc['tiers'] as $st) q('UPDATE {ticket_tiers} SET price = ? WHERE category_id = ? AND name = ?', [(int)$st['price'], $tc['id'], $st['name']]);
                }
            }
            addon_action('gatecraft_event_saved', [(int)$t['id'], $t]);
        }
    });
    audit('series.apply', 'event', $id, ['parts' => $parts, 'dates' => count($targets)]);
    flash('success', 'Applied to ' . plural(count($targets), 'date') . '.' . ($skipped ? ' Categories not found on some dates, left as they are: ' . implode(', ', array_keys($skipped)) . '.' : ''));
    redirect("/admin/events/$id/repeat");
}

function a_series_publish(int $id): void
{
    $ev = admin_event($id);
    set_back("/admin/events/$id/repeat");
    if (empty($ev['series_id'])) fail('This event is not part of a series.');
    $n = 0; $notReady = 0;
    foreach (q("SELECT * FROM {events} WHERE series_id = ? AND status = 'draft' AND starts_at > ?", [$ev['series_id'], now()])->fetchAll() as $d) {
        if (!(int)qv('SELECT COUNT(*) FROM {ticket_categories} WHERE event_id = ? AND is_active = 1', [$d['id']])) { $notReady++; continue; }
        q("UPDATE {events} SET status = 'published', updated_at = ? WHERE id = ?", [now(), $d['id']]);
        addon_action('gatecraft_event_saved', [(int)$d['id'], $d]);
        $n++;
    }
    audit('series.publish', 'event', $id, ['published' => $n]);
    flash($n ? 'success' : 'info', $n ? plural($n, 'date') . ' published.' . ($notReady ? ' ' . plural($notReady, 'draft') . ' left as drafts: no ticket category yet.' : '') : 'There were no draft dates ready to publish.');
    redirect("/admin/events/$id/repeat");
}

/** Delete the draft dates of the series that have no bookings (never this one). */
function a_series_clean(int $id): void
{
    $ev = admin_event($id);
    set_back("/admin/events/$id/repeat");
    if (empty($ev['series_id'])) fail('This event is not part of a series.');
    $n = 0;
    foreach (q("SELECT * FROM {events} WHERE series_id = ? AND id <> ? AND status = 'draft'", [$ev['series_id'], $id])->fetchAll() as $d) {
        if (qv('SELECT 1 FROM {orders} WHERE event_id = ? LIMIT 1', [$d['id']])) continue;
        $files = q('SELECT logo, image FROM {event_sponsors} WHERE event_id = ?', [$d['id']])->fetchAll();
        q('DELETE FROM {events} WHERE id = ?', [$d['id']]);
        delete_upload($d['cover_image'] ?: null);
        foreach ($files as $f) { delete_upload($f['logo'] ?: null); delete_upload($f['image'] ?: null); }
        $n++;
    }
    audit('series.clean', 'event', $id, ['deleted' => $n]);
    flash('success', $n ? plural($n, 'draft date') . ' deleted.' : 'There were no draft dates without bookings.');
    redirect("/admin/events/$id/repeat");
}

/** Take this event out of its series. It keeps everything else. */
function a_series_leave(int $id): void
{
    $ev = admin_event($id);
    q('UPDATE {events} SET series_id = NULL WHERE id = ?', [$id]);
    audit('series.leave', 'event', $id, ['series' => $ev['series_id']]);
    flash('success', 'This event is no longer part of the series.');
    redirect("/admin/events/$id/repeat");
}
