<?php
declare(strict_types=1);

namespace Gatecraft;

use RuntimeException;

if (!defined('ABSPATH')) exit;

/*
 * PayPal payments (Orders API v2). The buyer approves the payment on PayPal's page; Gatecraft then captures it and
 * confirms the booking only after checking that the captured payment belongs to this booking (the PayPal order this
 * booking started, its custom_id) and is for the booking's exact total and currency. A signed webhook covers a buyer who
 * closes the browser before coming back: PayPal's own verification call checks every webhook before it is used.
 * Keys come from wp-config.php only: GATECRAFT_PAYPAL_CLIENT_ID, GATECRAFT_PAYPAL_SECRET, GATECRAFT_PAYPAL_WEBHOOK_ID,
 * and GATECRAFT_PAYPAL_SANDBOX (true for PayPal's test system).
 */

/** Currencies Gatecraft sells in that PayPal accepts (from PayPal's list, as in the Business Edition), with the decimals PayPal expects. */
const PAYPAL_CURRENCIES = ['AUD' => 2, 'CAD' => 2, 'CHF' => 2, 'CZK' => 2, 'DKK' => 2, 'EUR' => 2, 'GBP' => 2, 'HKD' => 2, 'JPY' => 0, 'MXN' => 2, 'NOK' => 2,
    'NZD' => 2, 'PHP' => 2, 'PLN' => 2, 'SEK' => 2, 'SGD' => 2, 'THB' => 2, 'TWD' => 0, 'USD' => 2];
const PAYPAL_HOSTS = ['www.paypal.com', 'www.sandbox.paypal.com'];

add_filter('gatecraft_setting_defaults', fn(array $d) => $d + ['pay_paypal' => '0']);
add_filter('gatecraft_setting_rules', fn(array $r, string $tab) => $tab === 'checkout' ? $r + ['pay_paypal' => ['bool']] : $r, 10, 2);
add_filter('gatecraft_integration_blocks', function (array $blocks) {
    $id = (string)cfg('paypal_client_id');
    $blocks[] = ['PayPal payments', paypal_ready() && cfg('paypal_webhook_id') !== '', [
        'Mode' => $id === '' ? 'Not set' : (cfg('paypal_sandbox') ? 'Sandbox (test)' : 'Live'),
        'Client ID' => $id === '' ? 'Not set' : substr($id, 0, 6) . '…' . substr($id, -4),
        'Secret' => cfg('paypal_secret') !== '' ? 'Set on server' : 'Not set',
        'Webhook ID' => cfg('paypal_webhook_id') !== '' ? 'Set on server' : 'Not set',
        'Webhook address to register' => url('/webhooks/paypal'),
        'Webhook events' => 'CHECKOUT.ORDER.APPROVED, PAYMENT.CAPTURE.COMPLETED, PAYMENT.CAPTURE.DENIED, PAYMENT.CAPTURE.REFUNDED',
    ]];
    return $blocks;
});

/** Send the buyer to PayPal's page (PayPal's hosts are allowed for this one redirect only). */
function paypal_redirect(string $url): never
{
    add_filter('allowed_redirect_hosts', fn(array $h) => array_merge($h, PAYPAL_HOSTS));
    redirect($url);
}

/** Keys are set (whether or not PayPal is switched on in the checkout settings). */
function paypal_ready(): bool
{
    return cfg('paypal_client_id') !== '' && cfg('paypal_secret') !== '';
}

/** PayPal is switched on and its keys are set. Whether an event can offer it also depends on its currency (paypal_takes()). */
function paypal_enabled(): bool
{
    return setting_on('pay_paypal') && paypal_ready();
}

/** PayPal takes payments in this currency. */
function paypal_takes(string $currency): bool
{
    return isset(PAYPAL_CURRENCIES[strtoupper($currency)]);
}

function paypal_base(): string
{
    return cfg('paypal_sandbox') ? 'https://api-m.sandbox.paypal.com' : 'https://api-m.paypal.com';
}

/** An access token, kept until shortly before it expires. */
function paypal_token(): string
{
    $key = 'gatecraft_paypal_token_' . substr(hash('sha256', cfg('paypal_client_id') . '|' . paypal_base()), 0, 12);
    $t = get_transient($key);
    if (is_string($t) && $t !== '') return $t;
    $res = wp_remote_post(paypal_base() . '/v1/oauth2/token', ['timeout' => 20, 'headers' => ['Authorization' => 'Basic ' . base64_encode(cfg('paypal_client_id') . ':' . cfg('paypal_secret'))],
        'body' => ['grant_type' => 'client_credentials']]);
    $data = is_wp_error($res) ? [] : (json_decode((string)wp_remote_retrieve_body($res), true) ?: []);
    if (is_wp_error($res) || (int)wp_remote_retrieve_response_code($res) !== 200 || empty($data['access_token'])) {
        log_debug('paypal token ' . (is_wp_error($res) ? $res->get_error_message() : (int)wp_remote_retrieve_response_code($res)));
        throw new RuntimeException(esc_html('Payment provider error'), is_wp_error($res) ? 0 : (int)wp_remote_retrieve_response_code($res));
    }
    set_transient($key, (string)$data['access_token'], max(60, (int)($data['expires_in'] ?? 3600) - 120));
    return (string)$data['access_token'];
}

/** One call to PayPal's REST API. Throws RuntimeException (code = HTTP status, 0 when PayPal could not be reached). */
function paypal_api(string $method, string $path, array|string|null $body = null, ?string $requestId = null): array
{
    $headers = ['Authorization' => 'Bearer ' . paypal_token(), 'Content-Type' => 'application/json', 'Prefer' => 'return=representation'];
    if ($requestId) $headers['PayPal-Request-Id'] = $requestId;
    $res = wp_remote_request(paypal_base() . $path, ['method' => $method, 'timeout' => 25, 'headers' => $headers, 'body' => $body === null ? null : (is_string($body) ? $body : (string)wp_json_encode($body))]);
    $code = is_wp_error($res) ? 0 : (int)wp_remote_retrieve_response_code($res);
    $data = is_wp_error($res) ? [] : (json_decode((string)wp_remote_retrieve_body($res), true) ?: []);
    if ($code < 200 || $code >= 300) {
        log_debug('paypal ' . $path . ' ' . $code . ' ' . (string)($data['name'] ?? (is_wp_error($res) ? $res->get_error_message() : '')));
        throw new RuntimeException(esc_html('Payment provider error'), (int)$code); // the code is 0 when PayPal could not be reached
    }
    return $data;
}

/** A booking total in PayPal's amount format ("12.50", "1500" for yen), or null when PayPal cannot take it in that currency. */
function paypal_amount(int $minor, string $currency): ?string
{
    $cur = strtoupper($currency);
    if (!paypal_takes($cur) || $minor < 0) return null;
    $dec = PAYPAL_CURRENCIES[$cur];
    $ours = currency_decimals($cur);
    if ($dec < $ours && $minor % (10 ** ($ours - $dec)) !== 0) return null; // 12.50 Taiwan dollars cannot be paid with PayPal
    return number_format($minor / (10 ** $ours), $dec, '.', '');
}

/** The link to PayPal's approval page from an order, if it is on PayPal's own site. */
function paypal_approve_link(array $po): string
{
    foreach ((array)($po['links'] ?? []) as $l) {
        if (!in_array($l['rel'] ?? '', ['payer-action', 'approve'], true)) continue;
        $href = (string)($l['href'] ?? '');
        if (str_starts_with($href, 'https://') && in_array((string)wp_parse_url($href, PHP_URL_HOST), PAYPAL_HOSTS, true)) return $href;
    }
    return '';
}

/** Send the buyer to PayPal for a booking: reuse its open PayPal order, or start one. */
function paypal_checkout_url(array $order): string
{
    if (!paypal_ready()) fail('PayPal is not available.');
    // The booking row stays locked while PayPal is asked, so two clicks cannot start two payments. A PayPal order that was
    // already approved or paid is finished after the lock is released (confirming sends emails, which must not be undone).
    $step = tx(function () use ($order) {
        $o = q1('SELECT * FROM {orders} WHERE id = ? FOR UPDATE', [$order['id']]);
        if ($o['status'] !== 'pending_payment' || $o['payment_method'] !== 'paypal' || $o['expires_at'] <= ldate('Y-m-d H:i:s', time() + 120)) fail('This booking can no longer be paid. Please place a new booking.');
        if ($o['paypal_order_id']) {
            try {
                $po = paypal_api('GET', '/v2/checkout/orders/' . rawurlencode($o['paypal_order_id']));
                if (($po['status'] ?? '') === 'COMPLETED') return ['po' => $po];
                if (in_array($po['status'] ?? '', ['CREATED', 'PAYER_ACTION_REQUIRED'], true) && ($link = paypal_approve_link($po)) !== '') return ['link' => $link];
                if (($po['status'] ?? '') === 'APPROVED') return ['capture' => true];
            } catch (RuntimeException $ex) {
                if ($ex instanceof UserError) throw $ex;
                if (!($ex->getCode() >= 400 && $ex->getCode() < 500)) fail('We could not reach PayPal. Please try again in a moment.');
            }
        }
        // PayPal keeps an unapproved order for about three hours; the seats are held at least as long as the PayPal page.
        $exp = max(min(lstrtotime($o['expires_at']), time() + 3 * 3600), time() + 31 * 60);
        $value = paypal_amount((int)$o['total'], (string)$o['currency']);
        if ($value === null) fail('PayPal cannot take this amount in this currency. Please choose another way to pay.');
        q('UPDATE {orders} SET expires_at = GREATEST(expires_at, ?) WHERE id = ?', [ldate('Y-m-d H:i:s', $exp + 60), $o['id']]);
        $po = paypal_api('POST', '/v2/checkout/orders', [
            'intent' => 'CAPTURE',
            'purchase_units' => [[
                'reference_id' => (string)$o['id'], 'custom_id' => (string)$o['id'], 'description' => mb_substr((string)($order['event_title'] ?? 'Tickets') . ' (' . $o['reference'] . ')', 0, 127),
                'amount' => ['currency_code' => strtoupper($o['currency']), 'value' => $value],
            ]],
            'payment_source' => ['paypal' => ['experience_context' => [
                'brand_name' => mb_substr(setting('brand_name'), 0, 127), 'user_action' => 'PAY_NOW', 'shipping_preference' => 'NO_SHIPPING',
                'return_url' => order_link($order) . 'paypal', 'cancel_url' => order_link($order),
            ]]],
        ], 'gatecraft-order-' . $o['id'] . '-' . $exp);
        $link = paypal_approve_link($po);
        if (empty($po['id']) || !preg_match('/^[A-Z0-9]{8,40}$/', (string)$po['id']) || $link === '') throw new RuntimeException(esc_html('Payment provider error'));
        q('UPDATE {orders} SET paypal_order_id = ? WHERE id = ?', [$po['id'], $o['id']]);
        return ['link' => $link];
    });
    if (isset($step['link'])) return $step['link'];
    $o = get_order((int)$order['id']);
    $paid = isset($step['po']) ? paypal_confirm_from_order($o, $step['po']) : paypal_capture_and_confirm($o);
    fail($paid ? 'Your payment is confirmed. Your tickets are on their way by email.' : 'Payment is already being processed. Refresh this page in a moment.');
}

/**
 * Capture an approved PayPal order and confirm the booking if the payment matches it. Safe to call twice (the capture
 * is idempotent, and a booking already paid is left alone). Returns true when the booking is now paid.
 */
function paypal_capture_and_confirm(array $o): bool
{
    if (!$o['paypal_order_id']) return false;
    // Taking the money is Gatecraft's choice: only for a booking that is waiting for it, or whose hold ran out while its
    // seats are still free. A cancelled or full booking is never charged; PayPal lets the approval lapse.
    if (!($o['status'] === 'pending_payment' || ($o['status'] === 'expired' && order_still_fits($o)))) return $o['status'] === 'paid';
    try {
        $po = paypal_api('POST', '/v2/checkout/orders/' . rawurlencode($o['paypal_order_id']) . '/capture', [], 'gatecraft-capture-' . $o['id'] . '-' . $o['paypal_order_id']);
    } catch (RuntimeException $ex) {
        // Already captured (for example by the webhook): read the order instead.
        if ($ex->getCode() !== 422) throw $ex;
        $po = paypal_api('GET', '/v2/checkout/orders/' . rawurlencode($o['paypal_order_id']));
    }
    return paypal_confirm_from_order($o, $po);
}

/** Confirm a booking from a PayPal order object, after checking every detail against the booking. */
function paypal_confirm_from_order(array $o, array $po): bool
{
    $unit = (array)($po['purchase_units'][0] ?? []);
    $cap = (array)($unit['payments']['captures'][0] ?? []);
    $id = (int)$o['id'];
    if ((string)($po['id'] ?? '') !== (string)$o['paypal_order_id'] || (string)($unit['custom_id'] ?? '') !== (string)$id) {
        notify_staff('payment', 'Unmatched PayPal payment for booking ' . $o['reference'], 'PayPal reported a payment that this booking did not start. Not confirmed. Check PayPal.', '/admin/orders/' . $id);
        return false;
    }
    if (($cap['status'] ?? '') === 'PENDING') {
        // PayPal is still clearing it (an eCheck, a review): the PAYMENT.CAPTURE.COMPLETED webhook confirms it later.
        q("UPDATE {orders} SET paypal_capture_id = ? WHERE id = ? AND status = 'pending_payment'", [(string)($cap['id'] ?? ''), $id]);
        return false;
    }
    if (($cap['status'] ?? '') !== 'COMPLETED') return false;
    $amountOk = strtoupper((string)($cap['amount']['currency_code'] ?? '')) === strtoupper((string)$o['currency'])
        && paypal_amount((int)$o['total'], (string)$o['currency']) !== null
        && (string)($cap['amount']['value'] ?? '') === paypal_amount((int)$o['total'], (string)$o['currency']);
    if (!$amountOk) {
        log_debug('paypal amount mismatch booking ' . $id);
        notify_staff('payment', 'Payment mismatch on booking ' . $o['reference'], 'The PayPal amount did not match the booking total. Not confirmed.', '/admin/orders/' . $id);
        return false;
    }
    q('UPDATE {orders} SET paypal_capture_id = ? WHERE id = ?', [(string)($cap['id'] ?? ''), $id]);
    $now = get_order($id);
    if (in_array($now['status'], ['pending_payment', 'expired'], true)) return mark_paid($id, 'paypal');
    if ($now['status'] === 'paid') return true;
    if (in_array($now['status'], ['cancelled', 'rejected'], true)) notify_staff('payment', 'Payment received for closed booking ' . $o['reference'], 'Refund the buyer from the booking page.', '/admin/orders/' . $id);
    return false;
}

/** The buyer is back from PayPal: capture and confirm, then show the booking. */
function h_paypal_return(string $token): void
{
    rate_limit_or_abort('pay', 20, 600);
    $o = load_order_or_404($token);
    $sent = get_str('token');
    if ($o['payment_method'] === 'paypal' && $o['status'] === 'pending_payment' && $o['paypal_order_id'] && $sent !== '' && hash_equals((string)$o['paypal_order_id'], $sent)) {
        try {
            if (!paypal_capture_and_confirm($o) && get_order((int)$o['id'])['status'] !== 'paid') flash('info', 'PayPal is still confirming your payment. Your tickets arrive by email as soon as it is confirmed.');
        } catch (RuntimeException $ex) {
            flash('error', 'We could not confirm the PayPal payment yet. If PayPal took the money, your tickets arrive by email shortly.');
        }
    }
    redirect(order_path($token));
}

/** Refund the captured PayPal payment of a booking. Throws on failure, before anything changes. */
function paypal_refund(array $order): void
{
    if (!$order['paypal_capture_id']) fail('No PayPal payment found for this booking.');
    paypal_api('POST', '/v2/payments/captures/' . rawurlencode($order['paypal_capture_id']) . '/refund', [], 'gatecraft-refund-' . $order['id']);
}

/** Ask PayPal whether a webhook really comes from PayPal for this site's webhook. */
function paypal_webhook_verified(array $headers, string $payload): bool
{
    $wid = (string)cfg('paypal_webhook_id');
    if ($wid === '' || $payload === '' || !is_array(json_decode($payload, true))) return false;
    // PayPal's certificates are on its own API hosts; anything else is not asked about.
    $cert = (string)($headers['paypal-cert-url'] ?? '');
    if (!str_starts_with($cert, 'https://') || !in_array((string)wp_parse_url($cert, PHP_URL_HOST), ['api.paypal.com', 'api.sandbox.paypal.com', 'api-m.paypal.com', 'api-m.sandbox.paypal.com'], true)) return false;
    foreach (['paypal-auth-algo', 'paypal-cert-url', 'paypal-transmission-id', 'paypal-transmission-sig', 'paypal-transmission-time'] as $h) if (($headers[$h] ?? '') === '') return false;
    // Older than a day: refused without asking (PayPal retries for up to three days, so a real one comes again in time).
    $t = strtotime((string)$headers['paypal-transmission-time']);
    if (!$t || abs(time() - $t) > DAY_IN_SECONDS) return false;
    try {
        // The event goes back exactly as PayPal sent it: re-encoding it would change the bytes PayPal signed.
        $fields = (string)wp_json_encode(['auth_algo' => $headers['paypal-auth-algo'], 'cert_url' => $headers['paypal-cert-url'], 'transmission_id' => $headers['paypal-transmission-id'],
            'transmission_sig' => $headers['paypal-transmission-sig'], 'transmission_time' => $headers['paypal-transmission-time'], 'webhook_id' => $wid], JSON_UNESCAPED_SLASHES);
        $r = paypal_api('POST', '/v1/notifications/verify-webhook-signature', substr($fields, 0, -1) . ',"webhook_event":' . $payload . '}');
    } catch (RuntimeException $ex) {
        return false;
    }
    return ($r['verification_status'] ?? '') === 'SUCCESS';
}

/** Handle one verified webhook. Returns the HTTP status for PayPal (500 makes PayPal send it again). */
function paypal_handle_webhook(array $event): int
{
    $type = (string)($event['event_type'] ?? '');
    $res = (array)($event['resource'] ?? []);
    $orderId = $type === 'CHECKOUT.ORDER.APPROVED' ? (string)($res['id'] ?? '') : (string)($res['supplementary_data']['related_ids']['order_id'] ?? '');
    if (!preg_match('/^[A-Z0-9]{8,40}$/', $orderId)) return 200;
    $id = (int)qv('SELECT id FROM {orders} WHERE paypal_order_id = ?', [$orderId]);
    $o = $id ? get_order($id) : null;
    if (!$o) return 200;
    try {
        if ($type === 'CHECKOUT.ORDER.APPROVED' || $type === 'PAYMENT.CAPTURE.COMPLETED') {
            if ($o['status'] === 'paid') return 200;
            if ($type === 'CHECKOUT.ORDER.APPROVED' && !in_array($o['status'], ['pending_payment', 'expired'], true)) return 200;
            // Never trust the webhook's own copy: read the order from PayPal and confirm from that.
            $po = $type === 'CHECKOUT.ORDER.APPROVED' ? null : paypal_api('GET', '/v2/checkout/orders/' . rawurlencode($orderId));
            if ($po === null) paypal_capture_and_confirm($o); else paypal_confirm_from_order($o, $po);
        } elseif ($type === 'PAYMENT.CAPTURE.DENIED') {
            notify_staff('payment', 'PayPal payment denied for booking ' . $o['reference'], 'PayPal did not complete the payment. The booking stays unpaid and its hold runs out as usual.', '/admin/orders/' . $id);
        } elseif ($type === 'PAYMENT.CAPTURE.REFUNDED' && $o['status'] === 'paid') {
            notify_staff('payment', 'PayPal refund for booking ' . $o['reference'], 'A refund was made in PayPal. Mark the booking refunded in Gatecraft too, so the tickets stop working.', '/admin/orders/' . $id);
        }
    } catch (RuntimeException $ex) {
        if ($ex instanceof UserError) return 200;
        return 500;
    }
    return 200;
}

function h_paypal_webhook(): void
{
    header('Content-Type: text/plain; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    rate_limit_or_abort('paypal-webhook', 300, 600); // each webhook costs two calls to PayPal
    $payload = trim((string)file_get_contents('php://input', false, null, 0, 1024 * 1024));
    $event = json_decode($payload, true);
    $headers = [];
    foreach (['paypal-auth-algo', 'paypal-cert-url', 'paypal-transmission-id', 'paypal-transmission-sig', 'paypal-transmission-time'] as $h) {
        $headers[$h] = sanitize_text_field(server('HTTP_' . strtoupper(str_replace('-', '_', $h))));
    }
    // 1. Authenticate with PayPal's verification call; nothing is read from an unverified webhook.
    if (!is_array($event) || !paypal_webhook_verified($headers, $payload)) { status_header(400); echo esc_html('invalid'); exit; }
    // 2. Only then handle it.
    $code = paypal_handle_webhook($event);
    status_header($code);
    echo esc_html($code === 200 ? 'ok' : 'retry');
    exit;
}
