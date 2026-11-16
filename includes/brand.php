<?php
declare(strict_types=1);

namespace Gatecraft;

use WP_User, WP_Error, WP_Session_Tokens, WP_CLI, RuntimeException, Throwable, Exception, DateTime, DateTimeImmutable, ZipArchive;

if (!defined('ABSPATH')) exit;

/*
 * The Gatecraft brand: the mark, the living gate and the "Powered by Gatecraft" line.
 *
 * The mark is a gate made of 52 dots, a crowd as a whole, plus a larger red dot in the doorway for the moment the doors
 * open. The dots are never a count of people: the gate fills by the share of places sold (brand pack README).
 * GATE_DOTS lists the dots in the order they fill as tickets sell (from the ground up): x, y, radius, colour role
 * (k black, t teal, r red). The data comes from the brand pack (living-gate/gatecraft-gate-dots.json).
 */

const GATE_VIEWBOX = '10 12 78 78';
const GATE_GUEST = [49, 74, 6.5];
const GATE_COLORS = ['k' => '#0B0B0C', 't' => '#1F4B5E', 'r' => '#D40000'];
const GATE_DOTS = [
    [34, 86, 3.4, 'k'],
    [64, 86, 3.8, 'r'],
    [24, 86, 3.8, 'k'],
    [74, 86, 3.4, 'k'],
    [14, 86, 3.4, 'k'],
    [84, 86, 3.8, 't'],
    [34, 76, 3.4, 'k'],
    [64, 76, 3.4, 'k'],
    [24, 76, 3.4, 't'],
    [74, 76, 3.8, 'k'],
    [14, 76, 3.8, 'k'],
    [84, 76, 3.4, 'k'],
    [34, 66, 3.4, 't'],
    [64, 66, 3.8, 'k'],
    [24, 66, 3.8, 'k'],
    [74, 66, 3.4, 'k'],
    [14, 66, 3.4, 'k'],
    [84, 66, 3.8, 'r'],
    [34, 56, 3.8, 'k'],
    [64, 56, 3.4, 'k'],
    [24, 56, 3.4, 'k'],
    [74, 56, 3.8, 't'],
    [14, 56, 3.8, 'k'],
    [84, 56, 3.4, 'k'],
    [34, 46, 3.4, 'k'],
    [64, 46, 3.8, 'k'],
    [24, 46, 3.8, 'k'],
    [74, 46, 3.4, 'k'],
    [14, 46, 3.4, 't'],
    [84, 46, 3.8, 'k'],
    [44, 36, 3.8, 't'],
    [54, 36, 3.8, 'k'],
    [34, 36, 3.4, 'k'],
    [64, 36, 3.4, 'k'],
    [24, 36, 3.8, 'r'],
    [74, 36, 3.8, 'k'],
    [14, 36, 3.4, 'k'],
    [84, 36, 3.4, 'k'],
    [44, 26, 3.4, 'k'],
    [54, 26, 3.8, 'k'],
    [34, 26, 3.8, 'k'],
    [64, 26, 3.4, 't'],
    [24, 26, 3.4, 'k'],
    [74, 26, 3.8, 'k'],
    [14, 26, 3.8, 'k'],
    [84, 26, 3.4, 'k'],
    [44, 16, 3.8, 'k'],
    [54, 16, 3.4, 'k'],
    [34, 16, 3.8, 't'],
    [64, 16, 3.8, 'k'],
    [24, 16, 3.4, 'k'],
    [74, 16, 3.4, 'r']
];
/** The simplified 5 by 5 gate, for anything drawn below 32 px (the brand pack's mark-small). */
const GATE_SMALL = [[32, 14, 6.5, 't'], [50, 14, 6.5, 'k'], [68, 14, 6.5, 'k'], [14, 32, 6.5, 'k'], [32, 32, 6.5, 'k'], [50, 32, 6.5, 'k'], [68, 32, 6.5, 'k'], [86, 32, 6.5, 'k'], [14, 50, 6.5, 't'], [32, 50, 6.5, 'k'], [68, 50, 6.5, 'k'], [86, 50, 6.5, 'k'], [14, 68, 6.5, 'k'], [32, 68, 6.5, 'k'], [68, 68, 6.5, 't'], [86, 68, 6.5, 'k'], [14, 86, 6.5, 'k'], [32, 86, 6.5, 'k'], [68, 86, 6.5, 'k'], [86, 86, 6.5, 'k'], [50, 78, 9, 'r']];

function gatecraft_mark_small(string $variant = 'color', string $class = 'gc-mark-sm'): string
{
    $rev = $variant === 'reversed';
    $out = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="7.5 7.5 85 85" class="' . e($class) . '" aria-hidden="true" focusable="false">';
    foreach (GATE_SMALL as [$x, $y, $r, $role]) {
        $fill = $rev && $role !== 'r' ? '#FFFFFF' : GATE_COLORS[$role];
        $out .= '<circle cx="' . $x . '" cy="' . $y . '" r="' . $r . '" fill="' . $fill . '"' . ($rev && $role === 't' ? ' fill-opacity="0.42"' : '') . '/>';
    }
    return $out . '</svg>';
}

/** The admin always looks like Gatecraft: these replace the organiser's colour inside the admin. Front-end branding is in Settings. */
/** The Gatecraft lockup: the mark and the wordmark. */
function gatecraft_lockup(bool $dark = false, string $href = '/admin'): string
{
    return '<a class="brand brand-gc" href="' . e($href) . '" aria-label="Gatecraft">' . gatecraft_mark($dark ? 'reversed' : 'color', 'brand-gc-mark')
        . '<img class="brand-gc-word" src="' . e(asset('brand/gatecraft-wordmark-' . ($dark ? 'white' : 'black') . '.svg')) . '" alt=""></a>';
}

/** Where Gatecraft lives on the web, for the "Powered by" link. Empty: the line is shown without a link. */
defined('GATECRAFT_HOME_URL') || define('GATECRAFT_HOME_URL', '');

/**
 * The gate as inline SVG.
 *   level   how much of the gate is filled, in dots (0 to 52, fractions allowed). Whole dots are drawn at full strength in
 *           fill order; the next dot is filled from the bottom by the fraction (by area); the rest are faint outlines.
 *           52 = the full mark.
 *   guest   draw the red guest in the doorway
 *   ring    index of the dot to ring (a guest's own place on their ticket), or null
 *   variant color (light backgrounds) or reversed (dark backgrounds)
 */
function gate_svg(float $level = 52, bool $guest = true, ?int $ring = null, string $variant = 'color', string $label = 'Gatecraft', string $class = 'gc-gate'): string
{
    static $uid = 0;
    $rev = $variant === 'reversed';
    $n = count(GATE_DOTS);
    $level = max(0.0, min((float)$n, $level));
    $whole = (int)floor($level + 1e-9);
    $frac = $level - $whole;
    $out = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="' . GATE_VIEWBOX . '" class="' . e($class . ($rev ? ' gc-gate-rev' : '')) . '" role="img" aria-label="' . e($label) . '" focusable="false" data-fill="' . round($level / $n, 4) . '">';
    foreach (GATE_DOTS as $i => [$x, $y, $r, $role]) {
        $fill = $rev && $role !== 'r' ? '#FFFFFF' : GATE_COLORS[$role];
        $base = $rev && $role === 't' ? 0.42 : 1.0;
        $on = $i < $whole;
        $op = $on ? $base : $base * 0.12;
        $out .= '<circle cx="' . $x . '" cy="' . $y . '" r="' . $r . '" fill="' . $fill . '"' . ($op < 1 ? ' fill-opacity="' . round($op, 3) . '"' : '') . ' class="gd gd-' . $role . ($on ? '' : ' gd-off') . '"/>';
        if ($i === $whole && $frac > 0.001) {
            // The dot being filled now: solid from the bottom up, cut where its filled area equals the fraction.
            $h = gate_fill_height($frac) * 2 * $r;
            $id = 'gcg' . (++$uid) . '-' . substr(md5((string)microtime(true)), 0, 6);
            $out .= '<clipPath id="' . $id . '"><rect x="' . ($x - $r) . '" y="' . round($y + $r - $h, 3) . '" width="' . (2 * $r) . '" height="' . round($h, 3) . '"/></clipPath>'
                . '<circle cx="' . $x . '" cy="' . $y . '" r="' . $r . '" fill="' . $fill . '"' . ($base < 1 ? ' fill-opacity="' . $base . '"' : '') . ' clip-path="url(#' . $id . ')" class="gd gd-' . $role . ' gd-part"/>';
        }
    }
    if ($ring !== null && isset(GATE_DOTS[$ring])) {
        [$x, $y, $r] = GATE_DOTS[$ring];
        $out .= '<circle cx="' . $x . '" cy="' . $y . '" r="' . ($r + 2.4) . '" fill="none" stroke="#D40000" stroke-width="1.6" class="gd-ring"/>';
    }
    if ($guest) $out .= '<circle cx="' . GATE_GUEST[0] . '" cy="' . GATE_GUEST[1] . '" r="' . GATE_GUEST[2] . '" fill="#D40000" class="gd-guest"/>';
    return $out . '</svg>';
}

/** Height, as a share of the diameter, of the bottom slice of a circle that holds $share of its area. */
function gate_fill_height(float $share): float
{
    $lo = 0.0; $hi = 1.0;
    for ($k = 0; $k < 30; $k++) {
        $m = ($lo + $hi) / 2;
        $d = 1 - 2 * $m; // distance of the cut line from the centre, as a share of the radius
        $area = (acos($d) - $d * sqrt(1 - $d * $d)) / M_PI;
        if ($area < $share) $lo = $m; else $hi = $m;
    }
    return ($lo + $hi) / 2;
}

/** The Gatecraft mark, drawn from the same data. */
function gatecraft_mark(string $variant = 'color', string $class = 'gc-mark'): string
{
    return gate_svg(count(GATE_DOTS), true, null, $variant, 'Gatecraft', $class);
}

/** Total places for an event: the places in its active ticket categories, capped by the event's or the venue's capacity. Null when there are none. */
function event_places(array $ev): ?int
{
    $sum = (int)qv('SELECT COALESCE(SUM(capacity), 0) FROM {ticket_categories} WHERE event_id = ? AND is_active = 1 AND capacity > 0', [(int)$ev['id']]);
    $cap = event_cap($ev);
    $places = $cap !== null && $sum > 0 ? min($cap, $sum) : ($cap ?? $sum);
    return $places > 0 ? $places : null;
}

/** The living gate of an event: places, places taken, dots filled and whether the doors are open. Null when the event has no limit. */
function event_gate(array $ev, ?array $held = null): ?array
{
    $places = event_places($ev);
    if (!$places) return null;
    $taken = min($places, ($held ?? held_counts((int)$ev['id']))['total']);
    $level = $taken / $places * count(GATE_DOTS); // the share of places taken, as an exact share of the gate
    $doorsAt = lstrtotime((string)($ev['doors_at'] ?: $ev['starts_at']));
    $endAt = lstrtotime((string)($ev['ends_at'] ?: $ev['starts_at'])) + ($ev['ends_at'] ? 0 : 6 * 3600);
    $open = $ev['status'] === 'published' && time() >= $doorsAt && time() <= $endAt;
    return ['places' => $places, 'taken' => $taken, 'level' => $level, 'share' => $taken / $places, 'doors' => $open, 'full' => $taken >= $places];
}

/** True when the site may leave "Powered by Gatecraft" off its public pages, tickets and emails (an add-on option). */
function powered_by_hidden(): bool
{
    return (bool)apply_filters('gatecraft_hide_powered_by', false);
}

/** "Powered by Gatecraft". Off on the public site and in emails unless the site owner turns it on (guideline 10). The admin always shows it. */
function powered_by(string $variant = 'color', ?string $href = null): string
{
    $mark = gatecraft_mark_small($variant, 'gc-pw-mark');
    $inner = $mark . '<span>Powered by <strong translate="no">Gatecraft</strong></span>';
    $cls = 'gc-powered gc-powered-' . ($variant === 'reversed' ? 'rev' : 'std');
    $href ??= GATECRAFT_HOME_URL;
    if ($href === '') return '<div class="' . $cls . '">' . $inner . '</div>';
    $ext = preg_match('#^https?://#', $href) === 1;
    return '<div class="' . $cls . '"><a href="' . e($href) . '"' . ($ext ? ' target="_blank" rel="noopener"' : '') . '>' . $inner . '</a></div>';
}

/** The same line for emails: plain text and a link, no images (many mail apps block them). */
function powered_by_email(): string
{
    $txt = 'Powered by Gatecraft';
    return GATECRAFT_HOME_URL !== ''
        ? '<a href="' . e(GATECRAFT_HOME_URL) . '" style="color:#9ca3af;text-decoration:none">' . $txt . '</a>'
        : '<span style="color:#9ca3af">' . $txt . '</span>';
}

/*
 * Links in the footer of the ticket pages: social channels with their own icons, the website, and other links with a
 * general icon. Set under Gatecraft > Settings > Content and messages.
 */
const FOOTER_CHANNELS = [
    'instagram' => ['Instagram', 'social_instagram'],
    'facebook' => ['Facebook', 'social_facebook'],
    'x' => ['X', 'social_x'],
    'linkedin' => ['LinkedIn', 'social_linkedin'],
    'website' => ['Website', 'social_website'],
];
const FOOTER_LINKS_MAX = 8;

/** "Label | https://address" per line (the label is optional); https:// and mailto: addresses. Returns [[label, url]] or throws the message of the first bad line. */
function footer_links_parse(string $raw): array
{
    $out = [];
    foreach (preg_split('/\R/', $raw) ?: [] as $n => $line) {
        $line = trim($line);
        if ($line === '') continue;
        $parts = array_map('trim', explode('|', $line, 2));
        [$label, $url] = count($parts) === 2 ? $parts : ['', $parts[0]];
        $ok = (preg_match('#^https://[^\s<>"]+$#i', $url) && filter_var($url, FILTER_VALIDATE_URL)) || (preg_match('#^mailto:[^\s<>"]+$#i', $url) && filter_var(substr($url, 7), FILTER_VALIDATE_EMAIL));
        if (!$ok) throw new \InvalidArgumentException('Line ' . (int)($n + 1) . ' of the other links needs an address that starts with https:// or mailto:');
        if ($label === '') $label = str_starts_with(strtolower($url), 'mailto:') ? substr($url, 7) : (string)preg_replace('#^www\.#i', '', (string)wp_parse_url($url, PHP_URL_HOST));
        $out[] = [mb_substr($label, 0, 40), $url];
    }
    if (count($out) > FOOTER_LINKS_MAX) throw new \InvalidArgumentException('Use at most ' . (int)FOOTER_LINKS_MAX . ' other links.');
    return $out;
}

/** The footer links in display order: [kind, label, url]. Kind is a channel, or link or mail for the other links. */
function footer_links(): array
{
    $out = [];
    foreach (FOOTER_CHANNELS as $kind => [$label, $key]) {
        $u = (string)setting($key);
        if (preg_match('#^https://#', $u)) $out[] = ['kind' => $kind, 'label' => $label, 'url' => $u];
    }
    try { $custom = footer_links_parse((string)setting('footer_links')); } catch (\InvalidArgumentException $e) { $custom = []; }
    foreach ($custom as [$label, $url]) $out[] = ['kind' => str_starts_with(strtolower($url), 'mailto:') ? 'mail' : 'link', 'label' => $label, 'url' => $url];
    return $out;
}

/** The icon of a footer link: the channel's own mark, or a general one. The marks are single-colour and take the text colour. */
function footer_icon(string $kind): string
{
    $brand = fn(string $p) => '<svg class="icon foot-ic" width="1em" height="1em" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" focusable="false">' . $p . '</svg>';
    $line = fn(string $p) => '<svg class="icon foot-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $p . '</svg>';
    return match ($kind) {
        'instagram' => $line('<rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4.2"/><circle cx="17.4" cy="6.6" r="0.6" fill="currentColor"/>'),
        'facebook' => $brand('<path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/>'),
        'x' => $brand('<path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.084 4.126H5.117z"/>'),
        'linkedin' => $brand('<path d="M20.447 20.452h-3.554v-5.569c0-1.328-.027-3.037-1.852-3.037-1.853 0-2.136 1.445-2.136 2.939v5.667H9.351V9h3.414v1.561h.046c.477-.9 1.637-1.85 3.37-1.85 3.601 0 4.267 2.37 4.267 5.455v6.286zM5.337 7.433c-1.144 0-2.063-.926-2.063-2.065 0-1.138.92-2.063 2.063-2.063 1.14 0 2.064.925 2.064 2.063 0 1.139-.925 2.065-2.064 2.065zm1.782 13.019H3.555V9h3.564v11.452zM22.225 0H1.771C.792 0 0 .774 0 1.729v20.542C0 23.227.792 24 1.771 24h20.451C23.2 24 24 23.227 24 22.271V1.729C24 .774 23.2 0 22.222 0h.003z"/>'),
        'website' => $line('<circle cx="12" cy="12" r="9"/><path d="M3 12h18"/><path d="M12 3c2.6 2.4 4 5.6 4 9s-1.4 6.6-4 9c-2.6-2.4-4-5.6-4-9s1.4-6.6 4-9z"/>'),
        'mail' => $line('<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/>'),
        default => $line('<path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/>'),
    };
}
