<?php
declare(strict_types=1);

namespace Gatecraft;

use RuntimeException;

if (!defined('ABSPATH')) exit;

/*
 * Razorpay payments (Payment Links), for hosts in India: the buyer pays with UPI, a card (RuPay too), netbanking or a
 * wallet on Razorpay's own page, so no Razorpay script runs on the site. A booking is confirmed only after Gatecraft
 * reads the payment link back from Razorpay's API and checks it is paid, for this booking (its reference), for the
 * booking's exact total, in INR. The signed return from Razorpay and the signed webhook only trigger that check.
 * Keys come from wp-config.php only: GATECRAFT_RAZORPAY_KEY_ID, GATECRAFT_RAZORPAY_KEY_SECRET and
 * GATECRAFT_RAZORPAY_WEBHOOK_SECRET.
 */

const RAZORPAY_API = 'https://api.razorpay.com';
const RAZORPAY_HOSTS = ['rzp.io'];
/** Razorpay's smallest payment: 1 rupee, in paise. */
const RAZORPAY_MIN = 100;

add_filter('gatecraft_setting_defaults', fn(array $d) => $d + ['pay_razorpay' => '0']);
add_filter('gatecraft_setting_rules', fn(array $r, string $tab) => $tab === 'checkout' ? $r + ['pay_razorpay' => ['bool']] : $r, 10, 2);

/** Keys are set (whether or not Razorpay is switched on in the checkout settings). */
function razorpay_ready(): bool
{
    return cfg('razorpay_key_id') !== '' && cfg('razorpay_key_secret') !== '';
}

/** Razorpay is switched on and its keys are set. An event offers it only in INR (razorpay_takes()). */
function razorpay_enabled(): bool
{
    return setting_on('pay_razorpay') && razorpay_ready();
}

/** Gatecraft takes Razorpay payments in Indian rupees only. */
function razorpay_takes(string $currency): bool
{
    return strtoupper($currency) === 'INR';
}

/** Send the buyer to Razorpay's page (Razorpay's link host is allowed for this one redirect only). */
function razorpay_redirect(string $url): never
{
    add_filter('allowed_redirect_hosts', fn(array $h) => array_merge($h, RAZORPAY_HOSTS));
    redirect($url);
}

/** One call to Razorpay's API. Throws RuntimeException (code = HTTP status, 0 when Razorpay could not be reached). */
function razorpay_api(string $method, string $path, ?array $body = null): array
{
    $res = wp_remote_request(RAZORPAY_API . $path, ['method' => $method, 'timeout' => 25,
        'headers' => ['Authorization' => 'Basic ' . base64_encode(cfg('razorpay_key_id') . ':' . cfg('razorpay_key_secret')), 'Content-Type' => 'application/json'],
        'body' => $body === null ? null : (string)wp_json_encode($body)]);
    $code = is_wp_error($res) ? 0 : (int)wp_remote_retrieve_response_code($res);
    $data = is_wp_error($res) ? [] : (json_decode((string)wp_remote_retrieve_body($res), true) ?: []);
    if ($code < 200 || $code >= 300) {
        log_debug('razorpay ' . $path . ' ' . $code . ' ' . (string)($data['error']['code'] ?? (is_wp_error($res) ? $res->get_error_message() : '')));
        throw new RuntimeException(esc_html('Payment provider error'), (int)$code);
    }
    return $data;
}

/** The payment page of a link, if it is on Razorpay's own link host. */
function razorpay_link_url(array $pl): string
{
    $u = (string)($pl['short_url'] ?? '');
    return str_starts_with($u, 'https://') && in_array((string)wp_parse_url($u, PHP_URL_HOST), RAZORPAY_HOSTS, true) ? $u : '';
}

/** Send the buyer to Razorpay for a booking: reuse its open payment link, or make one. */
function razorpay_checkout_url(array $order): string
{
    if (!razorpay_enabled()) fail('Razorpay is not available.');
    // The booking row stays locked while Razorpay is asked, so two clicks cannot make two links.
    $step = tx(function () use ($order) {
        $o = q1('SELECT * FROM {orders} WHERE id = ? FOR UPDATE', [$order['id']]);
        if ($o['status'] !== 'pending_payment' || $o['payment_method'] !== 'razorpay' || $o['expires_at'] <= ldate('Y-m-d H:i:s', time() + 120)) fail('This booking can no longer be paid. Please place a new booking.');
        if ($o['razorpay_link_id']) {
            try {
                $pl = razorpay_api('GET', '/v1/payment_links/' . rawurlencode($o['razorpay_link_id']));
            } catch (RuntimeException $ex) {
                fail('We could not reach Razorpay. Please try again in a moment.');
            }
            if (($pl['status'] ?? '') === 'paid') return ['pl' => $pl];
            if (($pl['status'] ?? '') === 'created' && ($u = razorpay_link_url($pl)) !== '') return ['link' => $u];
            fail('This booking can no longer be paid. Please place a new booking.'); // one link per booking: its reference is the link's
        }
        if (!razorpay_takes((string)$o['currency'])) fail('Razorpay is not available.');
        if ((int)$o['total'] < RAZORPAY_MIN) fail('Razorpay needs at least ₹1.00. Add a ticket, or choose another way to pay.');
        // Razorpay keeps a link open at least 15 minutes; the seats are held at least as long as the link.
        $exp = max(lstrtotime($o['expires_at']), time() + 16 * 60);
        q('UPDATE {orders} SET expires_at = GREATEST(expires_at, ?) WHERE id = ?', [ldate('Y-m-d H:i:s', $exp + 60), $o['id']]);
        try {
            $pl = razorpay_api('POST', '/v1/payment_links', [
                'amount' => (int)$o['total'], 'currency' => 'INR', 'accept_partial' => false, 'reference_id' => (string)$o['reference'],
                'description' => mb_substr((string)($order['event_title'] ?? 'Tickets') . ' (' . $o['reference'] . ')', 0, 2048),
                'customer' => ['name' => mb_substr((string)$o['buyer_name'], 0, 100), 'email' => (string)$o['buyer_email']],
                'notify' => ['sms' => false, 'email' => false], 'reminder_enable' => false, 'expire_by' => $exp,
                'notes' => ['booking' => (string)$o['id']], 'callback_url' => order_link($order) . 'razorpay', 'callback_method' => 'get',
            ]);
            if (!preg_match('/^plink_[A-Za-z0-9]{6,34}$/', (string)($pl['id'] ?? '')) || razorpay_link_url($pl) === '') throw new RuntimeException(esc_html('Payment provider error'));
        } catch (RuntimeException $ex) {
            // Razorpay may have made the link although the reply was lost (or a retry is refused because the reference
            // is taken): adopt this booking's own open link instead of failing on every later try.
            $pl = razorpay_find_link($o);
            if (!$pl) throw $ex;
        }
        $u = razorpay_link_url($pl);
        q('UPDATE {orders} SET razorpay_link_id = ? WHERE id = ?', [$pl['id'], $o['id']]);
        return ['link' => $u];
    });
    if (isset($step['link'])) return $step['link'];
    $paid = razorpay_confirm_from_link(get_order((int)$order['id']), $step['pl']) || get_order((int)$order['id'])['status'] === 'paid';
    if ($paid) flash('success', 'Your payment is confirmed. Your tickets are on their way by email.');
    else flash('info', 'Payment is already being processed. Refresh this page in a moment.');
    return order_link($order); // back to the booking page, which shows the message
}

/** This booking's open payment link at Razorpay, found by its reference, or null. Every detail must match the booking. */
function razorpay_find_link(array $o): ?array
{
    try {
        $list = razorpay_api('GET', '/v1/payment_links?reference_id=' . rawurlencode((string)$o['reference']));
    } catch (RuntimeException $ex) {
        return null;
    }
    foreach ((array)($list['payment_links'] ?? []) as $pl) {
        if (!is_array($pl) || !preg_match('/^plink_[A-Za-z0-9]{6,34}$/', (string)($pl['id'] ?? '')) || razorpay_link_url($pl) === '') continue;
        if (hash_equals((string)$o['reference'], (string)($pl['reference_id'] ?? '')) && (string)($pl['notes']['booking'] ?? '') === (string)$o['id']
            && (int)($pl['amount'] ?? -1) === (int)$o['total'] && strtoupper((string)($pl['currency'] ?? '')) === 'INR' && ($pl['status'] ?? '') === 'created') return $pl;
    }
    return null;
}

/** Read the booking's payment link from Razorpay and confirm the booking if it is paid in full. Safe to call twice. */
function razorpay_confirm(array $o): bool
{
    if ($o['status'] === 'paid') return true;
    if (!$o['razorpay_link_id']) return false;
    return razorpay_confirm_from_link($o, razorpay_api('GET', '/v1/payment_links/' . rawurlencode($o['razorpay_link_id'])));
}

/** Confirm a booking from a payment link read from Razorpay's API, after checking every detail against the booking. */
function razorpay_confirm_from_link(array $o, array $pl): bool
{
    $id = (int)$o['id'];
    if (($pl['status'] ?? '') !== 'paid') return false;
    $pay = '';
    foreach ((array)($pl['payments'] ?? []) as $p) if (($p['status'] ?? '') === 'captured') $pay = (string)($p['payment_id'] ?? '');
    $total = (int)$o['total'];
    $ok = hash_equals((string)$o['razorpay_link_id'], (string)($pl['id'] ?? '')) && hash_equals((string)$o['reference'], (string)($pl['reference_id'] ?? ''))
        && strtoupper((string)($pl['currency'] ?? '')) === strtoupper((string)$o['currency']) && razorpay_takes((string)$o['currency'])
        && (int)($pl['amount'] ?? -1) === $total && (int)($pl['amount_paid'] ?? -1) === $total && preg_match('/^pay_[A-Za-z0-9]{6,34}$/', $pay);
    if (!$ok) {
        log_debug('razorpay mismatch booking ' . $id);
        notify_staff('payment', 'Payment mismatch on booking ' . $o['reference'], 'The Razorpay payment did not match this booking. Not confirmed. Check Razorpay.', '/admin/orders/' . $id);
        return false;
    }
    q('UPDATE {orders} SET razorpay_payment_id = ? WHERE id = ?', [$pay, $id]);
    $now = get_order($id);
    if (in_array($now['status'], ['pending_payment', 'expired'], true)) return mark_paid($id, 'razorpay');
    if ($now['status'] === 'paid') return true;
    if (in_array($now['status'], ['cancelled', 'rejected'], true)) notify_staff('payment', 'Payment received for closed booking ' . $o['reference'], 'Refund the buyer from the booking page.', '/admin/orders/' . $id);
    return false;
}

/** The buyer is back from Razorpay: check the signed return, then confirm from Razorpay's API and show the booking. */
function h_razorpay_return(string $token): void
{
    rate_limit_or_abort('pay', 20, 600);
    $o = load_order_or_404($token);
    $f = [];
    foreach (['razorpay_payment_link_id', 'razorpay_payment_link_reference_id', 'razorpay_payment_link_status', 'razorpay_payment_id'] as $k) $f[] = get_str($k);
    $sig = get_str('razorpay_signature');
    $secret = (string)cfg('razorpay_key_secret');
    $signed = $secret !== '' && $sig !== '' && hash_equals(hash_hmac('sha256', implode('|', $f), $secret), $sig);
    if ($signed && $o['payment_method'] === 'razorpay' && in_array($o['status'], ['pending_payment', 'expired'], true) && $o['razorpay_link_id'] && hash_equals((string)$o['razorpay_link_id'], $f[0])) {
        try {
            // The webhook may have confirmed it a moment earlier: then it is confirmed, not still waiting.
            if (!razorpay_confirm($o) && get_order((int)$o['id'])['status'] !== 'paid') flash('info', 'Razorpay is still confirming your payment. Your tickets arrive by email as soon as it is confirmed.');
        } catch (RuntimeException $ex) {
            if ($ex instanceof UserError) throw $ex;
            flash('error', 'We could not confirm the Razorpay payment yet. If Razorpay took the money, your tickets arrive by email shortly.');
        }
    }
    redirect(order_path($token));
}

/** Refund the Razorpay payment of a booking in full. Throws on failure, before anything changes. */
function razorpay_refund(array $order): void
{
    if (!$order['razorpay_payment_id']) fail('No Razorpay payment found for this booking.');
    razorpay_api('POST', '/v1/payments/' . rawurlencode($order['razorpay_payment_id']) . '/refund', ['amount' => (int)$order['total'], 'receipt' => 'gatecraft-refund-' . (int)$order['id']]);
}

/** Handle one verified webhook. Returns the HTTP status for Razorpay (500 makes Razorpay send it again). Replays change nothing. */
function razorpay_handle_webhook(array $event): int
{
    $type = (string)($event['event'] ?? '');
    $p = (array)($event['payload'] ?? []);
    try {
        if (in_array($type, ['payment_link.paid', 'payment_link.expired', 'payment_link.cancelled'], true)) {
            $pl = (array)($p['payment_link']['entity'] ?? []);
            $lid = (string)($pl['id'] ?? '');
            if (!preg_match('/^plink_[A-Za-z0-9]{6,34}$/', $lid) || (string)($pl['reference_id'] ?? '') === '') return 200;
            $id = (int)qv("SELECT id FROM {orders} WHERE reference = ? AND razorpay_link_id = ? AND payment_method = 'razorpay'", [(string)$pl['reference_id'], $lid]);
            if (!$id) return 200;
            // Never trust the webhook's own copy of a payment: razorpay_confirm() reads the link from Razorpay.
            if ($type === 'payment_link.paid') { razorpay_confirm(get_order($id)); return 200; }
            // The link can no longer be paid: release the seats now instead of waiting for the hold to run out.
            if (q("UPDATE {orders} SET status = 'expired', closed_at = ? WHERE id = ? AND status = 'pending_payment'", [now(), $id])->rowCount() === 1) email_order($id, 'expired');
        } elseif (in_array($type, ['refund.processed', 'refund.failed'], true)) {
            $pid = (string)($p['refund']['entity']['payment_id'] ?? '');
            if (!preg_match('/^pay_[A-Za-z0-9]{6,34}$/', $pid)) return 200;
            $o = q1("SELECT id, reference, status FROM {orders} WHERE razorpay_payment_id = ? AND payment_method = 'razorpay'", [$pid]);
            if (!$o) return 200;
            if ($type === 'refund.processed' && $o['status'] === 'paid') {
                notify_staff('payment', 'Razorpay refund for booking ' . $o['reference'], 'A refund was made in Razorpay. Mark the booking refunded in Gatecraft too, so the tickets stop working.', '/admin/orders/' . $o['id']);
            } elseif ($type === 'refund.failed') {
                notify_staff('payment', 'Razorpay refund failed for booking ' . $o['reference'], 'Razorpay could not complete a refund for this booking. Check Razorpay, and return the money to the buyer another way if needed.', '/admin/orders/' . $o['id']);
            }
        }
    } catch (RuntimeException $ex) {
        return $ex instanceof UserError ? 200 : 500;
    }
    return 200;
}

function h_razorpay_webhook(): void
{
    header('Content-Type: text/plain; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    rate_limit_or_abort('razorpay-webhook', 300, 600);
    // The signature covers the exact bytes Razorpay sent: the body is checked before it is read or changed.
    $payload = (string)file_get_contents('php://input', false, null, 0, 1024 * 1024);
    $sig = server('HTTP_X_RAZORPAY_SIGNATURE');
    $secret = (string)cfg('razorpay_webhook_secret');
    $event = json_decode($payload, true);
    if ($secret === '' || $sig === '' || !hash_equals(hash_hmac('sha256', $payload, $secret), $sig) || !is_array($event)) { status_header(400); echo esc_html('invalid'); exit; }
    $code = razorpay_handle_webhook($event);
    status_header($code);
    echo esc_html($code === 200 ? 'ok' : 'retry');
    exit;
}
