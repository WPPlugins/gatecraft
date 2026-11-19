<?php
declare(strict_types=1);

namespace Gatecraft;

if (!defined('ABSPATH')) exit;

/*
 * High-demand protection: Cloudflare Turnstile at checkout, for events that switch it on. Turnstile is free and mostly
 * invisible; it asks for a click only when a visitor looks automated. Keys come from the server configuration.
 */
const TURNSTILE_SCRIPT = 'https://challenges.cloudflare.com/turnstile/v0/api.js'; // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Cloudflare Turnstile is a service the site owner opts into per event; its script must load from Cloudflare
const TURNSTILE_VERIFY = 'https://challenges.cloudflare.com/turnstile/v0/siteverify'; // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- server-side verification endpoint of the Turnstile service

function bot_check_ready(): bool
{
    return (string)cfg('turnstile_site_key', '') !== '' && (string)cfg('turnstile_secret', '') !== '';
}

/** True when this event's checkout must pass the person check. */
function bot_check_on(array $ev): bool
{
    return !empty($ev['bot_check']) && bot_check_ready();
}

/** The widget for the checkout form. The script is loaded only on pages that show it. */
function bot_check_field(array $ev): string
{
    if (!bot_check_on($ev)) return '';
    // Cloudflare serves this script unversioned by design, so no version is added.
    wp_enqueue_script('gatecraft-turnstile', TURNSTILE_SCRIPT, [], null, ['in_footer' => true, 'strategy' => 'defer']); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Cloudflare serves this script unversioned by design
    return '<div class="bot-check"><div class="cf-turnstile" data-sitekey="' . esc_attr((string)cfg('turnstile_site_key')) . '" data-action="checkout" data-theme="auto" data-size="flexible" data-language="'
        . esc_attr(current_language()) . '"></div><p class="tiny muted">' . esc_html('A quick check that you are a person, because tickets for this event are in high demand.') . '</p></div>';
}

/** Checks the Turnstile answer posted with the form. Refuses when Cloudflare cannot be reached: high-demand sales fail closed. */
function bot_check_verify(): void
{
    $token = post('cf-turnstile-response');
    if ($token === '' || strlen($token) > 2048) fail('Please complete the check above the button. It confirms you are a person.');
    $r = wp_remote_post(TURNSTILE_VERIFY, ['timeout' => 8, 'body' => ['secret' => (string)cfg('turnstile_secret'), 'response' => $token, 'remoteip' => client_ip()]]);
    $j = is_wp_error($r) ? null : json_decode(wp_remote_retrieve_body($r), true);
    if (!is_array($j)) fail('We could not run the check that you are a person. Please try again in a moment.');
    $host = strtolower((string)wp_parse_url((string)cfg('base_url'), PHP_URL_HOST));
    // Cloudflare's published test keys answer for example.com, so the address check is skipped only for them.
    $testKey = (bool)preg_match('/^[123]x0{31}AA$/', (string)cfg('turnstile_secret'));
    if (empty($j['success']) || (!$testKey && (($j['action'] ?? '') !== 'checkout' || strtolower((string)($j['hostname'] ?? '')) !== $host))) {
        rate_limit('checkout', client_ip(), 20, 600); // a failed check counts toward the checkout limit on this address
        fail('The check that you are a person did not pass. Please try again.');
    }
}

add_action('gatecraft_checkout_verify', function (array $ev) {
    if (bot_check_on($ev)) bot_check_verify();
});
add_action('gatecraft_slot_checkout_before_submit', function (array $ctx) {
    echo wp_kses( bot_check_field($ctx['ev']), allowed_html() );
});
add_action('gatecraft_slot_event_form_visibility', function (array $ctx) {
    $ev = $ctx['ev'];
    echo '<input type="hidden" name="bot_check_sent" value="1">';
    echo wp_kses(field('checkbox', 'bot_check', 'High-demand protection', (int)($ev['bot_check'] ?? 0), ['help' => bot_check_ready()
        ? 'Buyers pass a quick person check (Cloudflare Turnstile) before booking, so bots cannot take the tickets. Most people never see a puzzle.'
        : 'Needs Cloudflare Turnstile keys on the server first. See Settings, Integrations.']), allowed_html());
});
add_action('gatecraft_slot_settings_security_bots', function () {
    echo '<p class="small muted mt-16">' . esc_html(bot_check_ready() ? 'High-demand protection is ready. Switch it on for an event on the event page, under Visibility.' : 'High-demand protection (a quick person check at checkout) needs Cloudflare Turnstile keys on the server. See Integrations.') . '</p>';
});
add_filter('gatecraft_integration_blocks', function (array $blocks) {
    $mask = fn(string $v) => $v === '' ? 'Not set' : (strlen($v) > 12 ? substr($v, 0, 7) . '…' . substr($v, -4) : 'Set');
    $at = array_search('Email sending', array_column($blocks, 0), true);
    array_splice($blocks, $at === false ? count($blocks) : (int)$at, 0, [
        ['High-demand protection (Cloudflare Turnstile)', bot_check_ready(), ['Site key' => $mask((string)cfg('turnstile_site_key')), 'Secret key' => cfg('turnstile_secret') ? 'Set on server' : 'Not set',
            'Where to get the keys' => 'Cloudflare dashboard, Turnstile, Add widget. Add this site\'s domain and choose the Managed mode.', 'Events using it' => (string)(int)qv('SELECT COUNT(*) FROM {events} WHERE bot_check = 1 AND status = \'published\'')]],
    ]);
    return $blocks;
});
