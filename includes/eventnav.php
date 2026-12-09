<?php
namespace Gatecraft;

defined('ABSPATH') || exit;

/*
 * Event navigation, as in the Business Edition: a few sections in the order an event is worked, each with its own views.
 *   Event page  what does the public page say?
 *   Tickets     what am I selling, and on what terms?
 *   Promote     how do people find it?
 *   Guests      who is coming, and how did it go?
 *   Messages    what have I told them?
 * The tab keys and addresses stay as they were, so links and bookmarks keep working. A section shows only the views
 * that exist on this site (Gatecraft Pro adds some); a section with none is hidden.
 */
const EVENT_SECTIONS = [
    'page' => ['Event page', ['details', 'design', 'questions', 'sponsors', 'languages']],
    'tickets' => ['Tickets', ['tickets', 'discounts', 'transfers']],
    'promote' => ['Promote', ['links']],
    'guests' => ['Guests', ['attendees', 'waitlist', 'wrapup']],
    'messages' => ['Messages', ['emails', 'announcements']],
];

/** Names of the views inside a section. Anything not listed keeps the label its add-on gave it. */
const EVENT_VIEW_LABELS = [
    'details' => 'Details', 'design' => 'Page design', 'questions' => 'Checkout questions', 'sponsors' => 'Sponsors', 'languages' => 'Languages',
    'tickets' => 'Ticket types', 'discounts' => 'Discounts', 'transfers' => 'Transfers', 'links' => 'Tracking links',
    'attendees' => 'Guest list', 'waitlist' => 'Waiting list', 'wrapup' => 'Wrap-up', 'emails' => 'Emails', 'announcements' => 'Announcements',
];

/** Views reached from the ⋯ menu rather than a section: occasional jobs. Tabs an add-on adds outside the sections go there too. */
const EVENT_MENU_VIEWS = ['repeat' => 'Repeat dates', 'duplicate' => 'Duplicate', 'backup' => 'Backup and export'];

/**
 * The navigation for one event: sections with their views, the active section, and the ⋯ menu.
 * $tabs is the filtered tab list [key => [label, path suffix]].
 */
function event_nav(array $ev, array $tabs, string $on): array
{
    $sections = (array)apply_filters('gatecraft_event_sections', EVENT_SECTIONS, $ev);
    $base = '/admin/events/' . (int)$ev['id'];
    $placed = [];
    $out = [];
    $active = null;
    foreach ($sections as $key => [$label, $views]) {
        $vis = [];
        foreach ($views as $v) {
            if (!isset($tabs[$v])) continue;
            $placed[] = $v;
            $vis[$v] = [EVENT_VIEW_LABELS[$v] ?? $tabs[$v][0], $base . $tabs[$v][1]];
        }
        if (!$vis) continue;
        if (isset($vis[$on])) $active = $key;
        $out[$key] = ['label' => $label, 'views' => $vis, 'href' => reset($vis)[1]];
    }
    $tabs['duplicate'] = ['Duplicate', '/duplicate'];
    $menu = [];
    // Known jobs first, in a fixed order, then anything an add-on added.
    foreach (array_merge(array_keys(EVENT_MENU_VIEWS), array_keys($tabs)) as $k) {
        if (!isset($tabs[$k]) || isset($menu[$k]) || in_array($k, $placed, true)) continue;
        $menu[$k] = [EVENT_MENU_VIEWS[$k] ?? $tabs[$k][0], $base . $tabs[$k][1]];
    }
    return ['sections' => $out, 'active' => $active, 'menu' => $menu];
}
