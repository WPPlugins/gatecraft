<?php
declare(strict_types=1);

namespace Gatecraft;

use WP_User, WP_Error, WP_Session_Tokens, WP_CLI, RuntimeException, Throwable, Exception, DateTime, DateTimeImmutable, ZipArchive;

if (!defined('ABSPATH')) exit;

/*
 * Extension points for add-ons. The free plugin contains no add-on logic: it only offers places to plug in,
 * and shows data that already exists (for example orders an add-on put on hold) so nothing breaks if the add-on
 * is removed.
 *
 * These hooks and the functions in api.php are the connection other plugins may rely on (GATECRAFT_API, now 1).
 * Removing a hook, or changing its arguments in a way that breaks a caller, needs GATECRAFT_API raised. Hooks on the
 * booking and door paths run through addon_filter() and addon_action() (end of this file): a failing function is
 * skipped and logged. Closed (a failure refuses the booking): checkout_verify, checkout_answers, buyer_billing,
 * category_needs_approval. gatecraft_order_paid_tx is not guarded: it runs inside the booking's transaction, and a
 * failure there must roll the booking back.
 *
 * Filters
 *   gatecraft_features          string[]  names of features an add-on provides, see feature()
 *   gatecraft_admin_routes      array     admin routes [method, path, handler, permission]
 *   gatecraft_public_routes     array     public routes
 *   gatecraft_admin_pages       array     wp-admin submenu pages [slug => [label, capability, route]]
 *   gatecraft_template_dirs     string[]  folders searched for templates, first match wins
 *   gatecraft_setting_defaults  array     extra settings [key => default]
 *   gatecraft_setting_rules     array     validation rules for a settings tab, second argument is the tab
 *   gatecraft_setting_tabs      array     settings tabs [key => label]
 *   gatecraft_email_templates   array     extra email templates
 *   gatecraft_alert_types       array     extra staff alert types
 *   gatecraft_event_tabs        array     event screen tabs [key => [label, path suffix]]
 *   gatecraft_category_needs_approval  bool, category row
 *   gatecraft_discount_choice   array     chosen discount, see discount_choose()
 *   gatecraft_checkout_answers  array     validated checkout answers, see create_order()
 *   gatecraft_order_channel     int|null  id of the event's tracking link a new booking came through, see create_order()
 *   gatecraft_export_formats    string[]  export formats besides csv
 *   gatecraft_send_table        bool      return true after sending a table in your own format
 *   gatecraft_worker_jobs       array     results of background jobs, add yours
 *   gatecraft_settings_save     [values, old uploads], tab: extra settings saved with a settings tab
 *   gatecraft_manual_order_input  array   fields of a staff booking, see create_manual_order()
 *   gatecraft_ticket_qr_svg     string    ticket QR code as SVG ('' for the standard code), second argument is the code
 *   gatecraft_ticket_qr_png     string    ticket QR code as PNG ('' for the standard code), code and scale
 *   gatecraft_guest_pass_styles string[]  style handles for the guest pass look
 *   gatecraft_guest_pass_art    string    SVG drawn behind a guest pass
 *   gatecraft_page_language     ?string   the language a public page is in, from a multilingual plugin (see current_language())
 *   gatecraft_language_menu     string    the language menu's HTML, second argument true for the account and admin menus
 *   gatecraft_checkin_detail    string    the line door staff see after a scan that lets a ticket in or finds it used (plain text); order id, event id
 *
 * Actions
 *   gatecraft_slot_{name}       output inside a screen, see slot()
 *   gatecraft_event_saved       event id, old row or null
 *   gatecraft_category_saved    category id
 *   gatecraft_discount_saved    discount id
 *   gatecraft_event_tab_{tab}   event id: render a custom event tab
 *   gatecraft_order_paid        order id: a booking was confirmed (paid, free or added by staff)
 *   gatecraft_order_paid_tx     order id: inside the booking's transaction, before it is committed (for example an invoice number); a failure rolls the booking back
 *   gatecraft_ticket_checked_in ticket id, order id, event id: a ticket was let in at the door (scanner or staff booking)
 *   gatecraft_ticket_checkin_undone  ticket id, order id: staff undid a check-in
 *   gatecraft_checkout_verify   event row: before a booking is made; stop it with fail(), for example a person check or a members-only ticket
 */

/** Features the free plugin has itself (they were in Gatecraft Pro before WF.2026.3.0.0). */
const GATECRAFT_FREE_FEATURES = ['series', 'bot_check', 'security_check'];

/** True when this plugin or an add-on provides this feature (for example "approvals"). Used to show or hide related screens. */
function feature(string $name): bool
{
    return in_array($name, GATECRAFT_FREE_FEATURES, true) || in_array($name, (array)apply_filters('gatecraft_features', []), true);
}

/** A named place in a template where add-ons print their own (escaped) markup. */
function slot(string $name, array $ctx = []): void
{
    addon_action('gatecraft_slot_' . $name, [$ctx]);
}

/** True when something is attached to a slot, so a template can skip an empty wrapper. */
function slot_used(string $name): bool
{
    return has_action('gatecraft_slot_' . $name) !== false;
}

function template_dirs(): array
{
    return (array)apply_filters('gatecraft_template_dirs', [GATECRAFT_DIR . 'templates/']);
}

function setting_defaults(): array
{
    static $d = null;
    return $d ??= (array)apply_filters('gatecraft_setting_defaults', SETTING_DEFAULTS);
}

function email_templates(): array
{
    static $t = null;
    return $t ??= (array)apply_filters('gatecraft_email_templates', EMAIL_TEMPLATES);
}

function alert_types(): array
{
    static $t = null;
    return $t ??= (array)apply_filters('gatecraft_alert_types', ALERT_TYPES);
}

function admin_pages(): array
{
    static $p = null;
    return $p ??= (array)apply_filters('gatecraft_admin_pages', GATECRAFT_ADMIN_PAGES);
}

function setting_tabs(): array
{
    return (array)apply_filters('gatecraft_setting_tabs', SETTING_TABS);
}

/** Shown on Settings > About this plugin. */
const COPYRIGHT_LINE = 'Copyright © 2026 Gatecraft Japan. Released under the GNU General Public License, version 2 or later.';

/** Which build is running: free alone, free with the Pro add-on,. */
function edition_label(): string
{
    if (defined('GATECRAFT_PRO_VERSION')) return 'Free, with the Gatecraft Pro add-on WP.' . GATECRAFT_PRO_VERSION;
    return 'Free';
}

/*
 * Add-on hooks on the paths that take bookings and run the door are called through addon_filter() and addon_action().
 * Each attached function runs on its own: when one fails with an error, Gatecraft logs it, skips that function and
 * carries on with the others, so a broken add-on cannot stop bookings, payments or the door. A deliberate refusal
 * (fail(), Api\refuse()) still stops the booking. On a hook that guards a booking (closed), a failure refuses the
 * booking instead, because skipping the check could let through a booking it should have stopped.
 */

/** Runs a filter one attached function at a time. See above. */
function addon_filter(string $hook, mixed $value, array $args = [], bool $closed = false): mixed
{
    return addon_run($hook, true, $value, $args, $closed);
}

/** Runs an action one attached function at a time. See above. */
function addon_action(string $hook, array $args = [], bool $closed = false): void
{
    $GLOBALS['wp_actions'][$hook] = (int)($GLOBALS['wp_actions'][$hook] ?? 0) + 1;
    addon_run($hook, false, $args[0] ?? '', array_slice($args, 1), $closed);
}

function addon_run(string $hook, bool $filter, mixed $value, array $args, bool $closed): mixed
{
    global $wp_filter, $wp_current_filter;
    if (!isset($wp_filter[$hook]) || !$wp_filter[$hook] instanceof \WP_Hook) return $value;
    $groups = $wp_filter[$hook]->callbacks;
    ksort($groups, SORT_NUMERIC);
    $wp_current_filter[] = $hook;
    try {
        foreach ($groups as $group) {
            foreach ($group as $cb) {
                $n = (int)$cb['accepted_args'];
                $in = $n > 0 ? array_slice(array_merge([$value], $args), 0, $n) : [];
                try {
                    $out = call_user_func_array($cb['function'], $in);
                    if ($filter) $value = $out;
                } catch (UserError | AdminAbort $e) {
                    throw $e;
                } catch (Throwable $e) {
                    addon_failed($hook, $cb['function'], $e);
                    if ($closed) fail('Booking is not possible right now. Please try again later.');
                }
            }
        }
    } finally {
        array_pop($wp_current_filter);
    }
    return $value;
}

/** The plugin folder a hooked function comes from, for the log and the admin notice. */
function addon_owner(mixed $fn): string
{
    try {
        $r = is_array($fn) ? new \ReflectionMethod($fn[0], (string)$fn[1])
            : (is_string($fn) && str_contains($fn, '::') ? new \ReflectionMethod($fn) : new \ReflectionFunction(\Closure::fromCallable($fn)));
        $file = wp_normalize_path((string)$r->getFileName());
    } catch (Throwable) {
        return 'unknown';
    }
    $base = wp_normalize_path(WP_PLUGIN_DIR) . '/';
    return str_starts_with($file, $base) ? strtok(substr($file, strlen($base)), '/') : basename(dirname($file));
}

function addon_failed(string $hook, mixed $fn, Throwable $e): void
{
    $who = addon_owner($fn);
    error_log(sprintf('Gatecraft: the plugin %s failed on %s and was skipped: %s in %s:%d', $who, $hook, $e->getMessage(), $e->getFile(), $e->getLine())); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failing add-on must be visible to the site owner
    $seen = (array)get_option('gatecraft_addon_failures', []);
    $seen[$who . '|' . $hook] = time();
    update_option('gatecraft_addon_failures', array_slice($seen, -20, null, true), false);
}

// Admins see on Gatecraft screens which plugin failed in the last day. The details are in the debug log only.
add_action('admin_notices', function () {
    if (!function_exists(__NAMESPACE__ . '\\gatecraft_is_our_admin_page') || !gatecraft_is_our_admin_page() || !current_user_can('gatecraft_admin')) return;
    $recent = array_filter((array)get_option('gatecraft_addon_failures', []), fn($t) => (int)$t > time() - DAY_IN_SECONDS);
    if (!$recent) return;
    $list = [];
    foreach (array_keys($recent) as $k) { [$who, $hook] = explode('|', (string)$k, 2) + ['', '']; $list[$who][] = $hook; }
    foreach ($list as $who => $hooks) {
        echo '<div class="notice notice-warning"><p>' . esc_html(sprintf('The plugin %s had an error while working with Gatecraft (%s). Gatecraft carried on without it. Update that plugin, or ask its maker. The details are in the PHP error log.', $who, implode(', ', array_unique($hooks)))) . '</p></div>';
    }
});
