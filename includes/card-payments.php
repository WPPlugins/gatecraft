<?php
declare(strict_types=1);

namespace Gatecraft;

use WP_User, WP_Error, WP_Session_Tokens, WP_CLI, RuntimeException, Throwable, Exception, DateTime, DateTimeImmutable, ZipArchive;

if (!defined('ABSPATH')) exit;


// Card payments with Stripe Checkout, written for Gatecraft: direct calls to the Stripe REST API with wp_remote_request().
// No Stripe SDK or other library is bundled. Only server-side calls; card data never touches this server.

function stripe_api(string $method, string $path, array $fields = [], ?string $idempotencyKey = null): array
{
    $headers = ['Stripe-Version' => '2024-06-20', 'Authorization' => 'Basic ' . base64_encode(cfg('stripe_secret') . ':')];
    if ($idempotencyKey) $headers['Idempotency-Key'] = $idempotencyKey;
    $res = wp_remote_request('https://api.stripe.com/v1/' . ltrim($path, '/'), ['method' => $method, 'timeout' => 25, 'headers' => $headers,
        'body' => $method === 'POST' ? $fields : null]);
    $code = is_wp_error($res) ? 0 : (int)wp_remote_retrieve_response_code($res);
    $data = is_wp_error($res) ? [] : (json_decode((string)wp_remote_retrieve_body($res), true) ?: []);
    if ($code < 200 || $code >= 300) {
        log_debug('stripe ' . $path . ' ' . $code . ' ' . ($data['error']['message'] ?? (is_wp_error($res) ? $res->get_error_message() : '')));
        throw new RuntimeException(esc_html('Payment provider error'), (int)$code); // the code is 0 when Stripe could not be reached
    }
    return $data;
}

/**
 * The smallest amount Stripe accepts in a currency, in minor units, or null when Stripe lists none.
 * From Stripe's published table of minimum charge amounts (same table as the Business Edition). If the Stripe account
 * settles in another currency, Stripe may apply that currency's minimum after conversion; this covers the common case.
 */
function stripe_minimum(string $currency): ?int
{
    $min = ['USD' => 50, 'AED' => 200, 'AUD' => 50, 'BRL' => 50, 'CAD' => 50, 'CHF' => 50, 'CZK' => 1500, 'DKK' => 250, 'EUR' => 50, 'GBP' => 30,
        'HKD' => 400, 'IDR' => 50, 'INR' => 50, 'JPY' => 50, 'KRW' => 50, 'MXN' => 1000, 'MYR' => 200, 'NOK' => 300, 'NZD' => 50, 'PHP' => 50,
        'PLN' => 200, 'SEK' => 300, 'SGD' => 50, 'THB' => 1000, 'ZAR' => 50];
    return $min[strtoupper($currency)] ?? null;
}

/** Returns a Checkout URL for a pending order. Reuses an open session so the buyer cannot pay twice. */
function stripe_checkout_url(array $order): string
{
    if (cfg('stripe_secret', '') === '') fail('Card payment is not available.');
    // The order row stays locked while we talk to Stripe, so two clicks cannot open two sessions (and two charges).
    return tx(function () use ($order) {
        $o = q1('SELECT * FROM {orders} WHERE id = ? FOR UPDATE', [$order['id']]);
        if ($o['status'] !== 'pending_payment' || $o['expires_at'] <= ldate('Y-m-d H:i:s', time() + 120)) fail('This booking can no longer be paid. Please place a new booking.');
        $min = stripe_minimum((string)$o['currency']);
        if ($min !== null && (int)$o['total'] < $min) fail(sprintf('Card payment needs at least %s. Please contact the organiser to pay another way.', money($min, (string)$o['currency'])));

        if ($o['stripe_session_id']) {
            try {
                $s = stripe_api('GET', 'checkout/sessions/' . rawurlencode($o['stripe_session_id']));
                if (($s['status'] ?? '') === 'open' && !empty($s['url'])) return $s['url'];
                if (($s['status'] ?? '') === 'complete') fail('Payment is already being processed. Refresh this page in a moment.');
            } catch (RuntimeException $ex) {
                if ($ex instanceof UserError) throw $ex;
                // Stripe answered that it no longer knows that page (4xx): open a new one below. Otherwise we could not see whether
                // the earlier page is still open, and a second one could take a payment we no longer match, so ask to try again.
                if (!($ex->getCode() >= 400 && $ex->getCode() < 500)) fail('We could not reach the card payment service. Please try again in a moment.');
            }
        }

        // Stripe sessions live 30 minutes to 24 hours. The hold is extended to cover the session, so a completed
        // payment never lands on released stock. Konbini settles later: when the buyer chooses it, the webhook
        // extends the hold again to the end of the payment window (see stripe_konbini_started()).
        $exp = max(min(lstrtotime($o['expires_at']), time() + 23 * 3600), time() + 31 * 60);
        q('UPDATE {orders} SET expires_at = GREATEST(expires_at, ?) WHERE id = ?', [ldate('Y-m-d H:i:s', $exp + 60), $o['id']]);

        $methods = stripe_session_methods($o, $order);
        $f = [
            'mode' => 'payment',
            'success_url' => order_link($order) . '?paid=1',
            'cancel_url' => order_link($order),
            'client_reference_id' => (string)$o['id'],
            'customer_email' => $o['buyer_email'],
            'expires_at' => (string)$exp,
            'metadata[order_id]' => (string)$o['id'],
            'metadata[reference]' => $o['reference'],
            'payment_intent_data[metadata][order_id]' => (string)$o['id'],
        ];
        $items = order_items((int)$o['id']);
        $itemSum = array_sum(array_map(fn($it) => (int)$it['qty'] * (int)$it['unit_price'], $items));
        if ((int)$o['discount_amount'] > 0 || $itemSum !== (int)$o['total']) {
            // One line for the total keeps Stripe's amount equal to ours: after a discount, and when tax is added on top.
            $f['line_items[0][quantity]'] = '1';
            $f['line_items[0][price_data][currency]'] = strtolower($o['currency']);
            $f['line_items[0][price_data][unit_amount]'] = (string)$o['total'];
            $f['line_items[0][price_data][product_data][name]'] = $order['event_title'] . ' (' . plural(array_sum(array_column($items, 'qty')), 'ticket') . ((int)$o['discount_amount'] > 0 ? ', discount applied' : '') . ((int)($o['tax_amount'] ?? 0) > 0 && ($o['tax_mode'] ?? '') === 'exclusive' ? ', tax included' : '') . ')';
        } else {
            foreach (array_values($items) as $i => $it) {
                $f["line_items[$i][quantity]"] = (string)$it['qty'];
                $f["line_items[$i][price_data][currency]"] = strtolower($o['currency']);
                $f["line_items[$i][price_data][unit_amount]"] = (string)$it['unit_price'];
                $f["line_items[$i][price_data][product_data][name]"] = $order['event_title'] . ': ' . $it['category_name'];
            }
        }
        foreach ($methods['types'] as $i => $type) $f["payment_method_types[$i]"] = $type;
        if (in_array('konbini', $methods['types'], true)) $f['payment_method_options[konbini][expires_after_days]'] = (string)$methods['konbini_days'];
        if (in_array('us_bank_account', $methods['types'], true)) {
            // The buyer links their bank at once (Financial Connections), so the debit starts now; no microdeposits that take days.
            $f['payment_method_options[us_bank_account][verification_method]'] = 'instant';
            $f['payment_method_options[us_bank_account][financial_connections][permissions][0]'] = 'payment_method';
        }
        try {
            $s = stripe_api('POST', 'checkout/sessions', $f, 'order-' . $o['id'] . '-' . $exp . '-' . implode('.', $methods['types']));
        } catch (RuntimeException $ex) {
            if (count($methods['types']) === 1) throw $ex;
            // A method not switched on in the Stripe Dashboard makes Stripe refuse the session. Cards always work.
            foreach (array_keys($f) as $k) if (str_starts_with($k, 'payment_method_types[') || str_starts_with($k, 'payment_method_options[')) unset($f[$k]);
            $f['payment_method_types[0]'] = 'card';
            notify_staff('payment', 'Stripe refused a payment method', 'Only card payment was offered for booking ' . $o['reference'] . ' (' . implode(', ', array_slice($methods['types'], 1)) . ' refused). Check that these methods are switched on in your Stripe Dashboard, under Payment methods.', '/admin/settings?tab=checkout');
            $s = stripe_api('POST', 'checkout/sessions', $f, 'order-' . $o['id'] . '-' . $exp . '-card');
        }
        if (empty($s['url']) || empty($s['id'])) throw new RuntimeException('Payment provider error');
        q('UPDATE {orders} SET stripe_session_id = ? WHERE id = ?', [$s['id'], $o['id']]);
        if ($o['stripe_session_id'] && $o['stripe_session_id'] !== $s['id']) {
            try { stripe_api('POST', 'checkout/sessions/' . rawurlencode($o['stripe_session_id']) . '/expire'); } catch (RuntimeException $ex) { /* already closed */ }
        }
        return $s['url'];
    });
}

/** Days a konbini payment slip can stay open for this event: the setting, but never past the day before the event. 0 = not offered. */
function konbini_days_for(string $startsAt): int
{
    $days = setting_int('konbini_days', 1, 14);
    $untilEvent = (int)floor((lstrtotime($startsAt) - time()) / 86400) - 1;
    return max(0, min($days, $untilEvent));
}

/**
 * Local payment methods Stripe Checkout offers in Europe: [currencies, smallest total in minor units, name buyers see].
 * Each is paid on Stripe's page and confirmed at once, like a card. Each must also be switched on in the Stripe Dashboard;
 * if one is not, Stripe refuses the session and Gatecraft falls back to cards (stripe_checkout_url()).
 */
const STRIPE_LOCAL_METHODS = [
    'ideal' => [['eur'], 50, 'iDEAL'],
    'bancontact' => [['eur'], 50, 'Bancontact'],
    'eps' => [['eur'], 100, 'EPS'],
    'p24' => [['eur', 'pln'], 100, 'Przelewy24'],
    'blik' => [['pln'], 100, 'BLIK'],
    'twint' => [['chf'], 100, 'TWINT'],
];

/**
 * Payment methods Stripe Checkout offers in the United States, for bookings in US dollars:
 * [smallest total, largest total (null: none), name buyers see, setting]. Each is paid on Stripe's page and confirmed at once,
 * like a card, and refunded through Stripe. Limits are Stripe's (checked Nov 2026):
 * - Cash App Pay: from $0.50, no business maximum (Cash App sets a limit per buyer). docs.stripe.com/payments/cash-app-pay
 * - Amazon Pay: from $0.50 (a US Stripe account takes US dollars only). docs.stripe.com/payments/amazon-pay
 * - Affirm: $35 to $30,000. docs.stripe.com/payments/affirm
 * - Klarna: $1 to $10,000 (pay in 4 and pay in 30 days; financing to $30,000 needs a credit check). docs.stripe.com/payments/klarna
 * - Afterpay: $1 to $4,000 (pay in 4 to $2,000, monthly from $400). docs.stripe.com/payments/afterpay-clearpay
 * None needs a shipping address in Checkout. ACH bank debit is in STRIPE_DEBITS, because it takes days to clear.
 */
const STRIPE_US_METHODS = [
    'cashapp' => [50, null, 'Cash App Pay', 'pay_cashapp'],
    'amazon_pay' => [50, null, 'Amazon Pay', 'pay_amazon'],
    'affirm' => [3500, 3000000, 'Affirm', 'pay_later_us'],
    'klarna' => [100, 1000000, 'Klarna', 'pay_later_us'],
    'afterpay_clearpay' => [100, 400000, 'Afterpay', 'pay_later_us'],
];

/**
 * Bank debits that take days to clear: [currency, name buyers and staff see (stored in pay_option), smallest total,
 * days the event must be away at least, setting]. The seats stay held while the debit clears (stripe_debit_started()).
 * SEPA Direct Debit takes up to 14 days. ACH Direct Debit takes up to 4 business days (docs.stripe.com/payments/ach-direct-debit);
 * 7 days leaves room for weekends and holidays.
 */
const STRIPE_DEBITS = [
    'sepa_debit' => ['eur', 'SEPA Direct Debit', 50, 14, 'pay_sepa'],
    'us_bank_account' => ['usd', 'ACH bank debit', 50, 7, 'pay_ach'],
];

/** True when the booking is a bank debit (SEPA or ACH) already on its way: it must not be paid a second time. */
function stripe_debit_pending(array $o): bool
{
    return ($o['payment_method'] ?? '') === 'stripe' && in_array($o['pay_option'] ?? '', array_column(STRIPE_DEBITS, 1), true);
}

/** Stripe payment method types Gatecraft offers: type => [name, setting that switches it on here]. The Stripe setup page compares them with the Stripe account. */
function stripe_known_methods(): array
{
    $m = ['card' => ['Cards', 'pay_card'], 'konbini' => ['Konbini', 'pay_konbini'], 'paypay' => ['PayPay', 'pay_paypay_stripe']];
    foreach (STRIPE_DEBITS as $type => [, $name, , , $setting]) $m[$type] = [$name, $setting];
    foreach (STRIPE_LOCAL_METHODS as $type => [, , $name]) $m[$type] = [$name, 'pay_local_eu'];
    foreach (STRIPE_US_METHODS as $type => [, , $name, $setting]) $m[$type] = [$name, $setting];
    return $m;
}

/** Payment method types for a Stripe Checkout session, and the konbini window. Cards are always offered. */
function stripe_session_methods(array $o, array $order): array
{
    $types = ['card']; $days = 0;
    $cur = strtolower((string)$o['currency']);
    $jpy = $cur === 'jpy';
    $total = (int)$o['total'];
    if (setting_on('pay_local_eu')) {
        foreach (STRIPE_LOCAL_METHODS as $type => [$currencies, $min]) if (in_array($cur, $currencies, true) && $total >= $min) $types[] = $type;
    }
    if ($cur === 'usd') {
        foreach (STRIPE_US_METHODS as $type => [$min, $max, , $key]) if (setting_on($key) && $total >= $min && ($max === null || $total <= $max)) $types[] = $type;
    }
    foreach (STRIPE_DEBITS as $type => [$dcur, $name, $min, $days, $key]) {
        if ($cur !== $dcur || !setting_on($key) || $total < $min || !empty($o['decided_at'])) continue;
        $starts = (string)($order['starts_at'] ?? qv('SELECT starts_at FROM {events} WHERE id = ?', [$o['event_id']]));
        // One debit clearing at a time per buyer and per address: a debit holds seats for days, so it cannot be used to block an event.
        $open = (int)qv("SELECT COUNT(*) FROM {orders} WHERE status = 'pending_payment' AND pay_option = ? AND id <> ? AND (buyer_email = ? OR (ip_hash IS NOT NULL AND ip_hash = ?))",
            [$name, (int)($o['id'] ?? 0), (string)($o['buyer_email'] ?? ''), (string)($o['ip_hash'] ?? '')]);
        if (lstrtotime($starts) - time() >= $days * DAY_IN_SECONDS && $open === 0) $types[] = $type;
    }
    if ($jpy && setting_on('pay_paypay_stripe') && $total >= 50 && $total <= 1000000) $types[] = 'paypay';
    if ($jpy && setting_on('pay_konbini') && $total >= 120 && $total <= 300000 && empty($o['decided_at'])) {
        $days = konbini_days_for((string)($order['starts_at'] ?? qv('SELECT starts_at FROM {events} WHERE id = ?', [$o['event_id']])));
        if ($days > 0) $types[] = 'konbini';
    }
    return ['types' => $types, 'konbini_days' => $days];
}

/** What buyers see as the online payment choice, for an event in this currency (the site's when none is given). */
function stripe_choice_label(?string $currency = null): string
{
    $parts = ['Card', 'Apple Pay', 'Google Pay'];
    $cur = strtolower(currency_code($currency));
    if ($cur === 'jpy') {
        if (setting_on('pay_paypay_stripe')) $parts[] = 'PayPay';
        if (setting_on('pay_konbini')) $parts[] = 'convenience store';
    }
    if (setting_on('pay_local_eu')) foreach (STRIPE_LOCAL_METHODS as [$currencies, $min, $name]) if (in_array($cur, $currencies, true)) $parts[] = $name;
    if ($cur === 'usd') foreach (STRIPE_US_METHODS as [$min, $max, $name, $key]) if (setting_on($key)) $parts[] = $name;
    foreach (STRIPE_DEBITS as [$dcur, $name, , , $key]) if ($cur === $dcur && setting_on($key)) $parts[] = $name;
    $last = array_pop($parts);
    return implode(', ', $parts) . ' or ' . $last;
}

/** A checkout that completed unpaid: a bank debit (SEPA or ACH) still clearing, else konbini (its payment slip). */
function stripe_delayed_started(array $o, array $session): void
{
    // Which method it was decides how long the seats are held, so it must be known: when Stripe cannot be asked now,
    // the webhook answers 500 and Stripe sends it again later (stripe_handle_webhook()).
    // The method the buyer actually used (not the list offered): only a real ACH or SEPA debit holds seats for days.
    $pi = !empty($session['payment_intent']) ? stripe_api('GET', 'payment_intents/' . rawurlencode((string)$session['payment_intent']) . '?expand[]=payment_method') : [];
    $types = (array)($pi['payment_method_types'] ?? []);
    $used = (string)(is_array($pi['payment_method'] ?? null) ? ($pi['payment_method']['type'] ?? '') : '');
    $cur = strtolower((string)$o['currency']);
    if (($pi['status'] ?? '') === 'processing' && isset(STRIPE_DEBITS[$used]) && STRIPE_DEBITS[$used][0] === $cur) { stripe_debit_started($o, $used); return; }
    if ($cur === 'jpy' && ($used === 'konbini' || ($used === '' && (!$types || in_array('konbini', $types, true))))) { stripe_konbini_started($o, $session, $pi); return; }
    log_debug('stripe checkout completed unpaid with an unexpected method for booking ' . (int)$o['id']);
}

/** A bank debit is on its way: keep the seats until it clears (async_payment_succeeded or _failed), at most until the event. */
function stripe_debit_started(array $o, string $type): void
{
    [, $name, , $days] = STRIPE_DEBITS[$type];
    // At most until an hour before the event, and never longer than the debit can take (so seats cannot be blocked for weeks).
    $until = min(lstrtotime((string)$o['starts_at']) - 3600, time() + ($days + 1) * DAY_IN_SECONDS);
    q("UPDATE {orders} SET pay_option = ?, expires_at = GREATEST(expires_at, ?) WHERE id = ? AND status = 'pending_payment'", [$name, ldate('Y-m-d H:i:s', $until), $o['id']]);
    audit($type === 'sepa_debit' ? 'order.sepa_started' : 'order.debit_started', 'order', (int)$o['id'], ['method' => $name, 'until' => ldate('Y-m-d H:i:s', $until)]);
}

/** The buyer chose konbini on Stripe's page: keep the seats until the payment slip expires. */
function stripe_konbini_started(array $o, array $session, ?array $pi = null): void
{
    $days = konbini_days_for((string)$o['starts_at']);
    $slipEnds = time() + max(1, $days) * 86400 + 86400;
    $voucher = null;
    try {
        // The payment slip (hosted voucher) and its exact expiry come from the payment intent.
        $pi ??= !empty($session['payment_intent']) ? stripe_api('GET', 'payment_intents/' . rawurlencode((string)$session['payment_intent'])) : [];
        $k = $pi['next_action']['konbini_display_details'] ?? [];
        if (!empty($k['expires_at'])) $slipEnds = (int)$k['expires_at'];
        if (!empty($k['hosted_voucher_url']) && str_starts_with((string)$k['hosted_voucher_url'], 'https://')) $voucher = (string)$k['hosted_voucher_url'];
    } catch (RuntimeException $ex) {
        // Keep the estimate; the booking page then sends the buyer to Stripe's email for the slip.
    }
    $until = min($slipEnds + 3600, lstrtotime((string)$o['starts_at']) - 3600);
    q("UPDATE {orders} SET pay_option = 'Konbini', pay_instructions = ?, expires_at = GREATEST(expires_at, ?) WHERE id = ? AND status = 'pending_payment'", [$voucher, ldate('Y-m-d H:i:s', $until), $o['id']]);
    email_order((int)$o['id'], 'konbini_pending');
    audit('order.konbini_started', 'order', (int)$o['id'], ['until' => ldate('Y-m-d H:i:s', $until)]);
}

function stripe_refund(array $order): void
{
    if (!$order['stripe_session_id']) fail('No card payment found for this booking.');
    $s = stripe_api('GET', 'checkout/sessions/' . rawurlencode($order['stripe_session_id']));
    if (empty($s['payment_intent'])) fail('No card payment found for this booking.');
    stripe_api('POST', 'refunds', ['payment_intent' => $s['payment_intent'], 'metadata[order_id]' => (string)$order['id']], 'refund-' . $order['id']);
}

function stripe_signature_valid(string $payload, string $header, string $secret): bool
{
    $t = null; $sigs = [];
    foreach (explode(',', $header) as $part) {
        [$k, $v] = array_pad(explode('=', trim($part), 2), 2, '');
        if ($k === 't') $t = $v;
        if ($k === 'v1') $sigs[] = $v;
    }
    if ($t === null || !ctype_digit($t) || abs(time() - (int)$t) > 300) return false;
    $expected = hash_hmac('sha256', $t . '.' . $payload, $secret);
    foreach ($sigs as $s) if (hash_equals($expected, $s)) return true;
    return false;
}

function stripe_handle_webhook(string $payload, string $sigHeader): int
{
    $secret = (string)cfg('stripe_webhook_secret');
    if ($secret === '' || !stripe_signature_valid($payload, $sigHeader, $secret)) return 400;
    $event = json_decode($payload, true);
    $type = $event['type'] ?? '';
    $obj = $event['data']['object'] ?? [];
    if (in_array($type, ['checkout.session.completed', 'checkout.session.async_payment_failed'], true) && ($obj['payment_status'] ?? '') === 'unpaid') {
        // Paid later: konbini (the buyer has a payment slip) or a bank debit, SEPA or ACH (on its way); or it failed.
        $o = get_order((int)($obj['client_reference_id'] ?? 0));
        if (!$o || $o['status'] !== 'pending_payment' || (string)$o['stripe_session_id'] !== (string)($obj['id'] ?? '')) return 200;
        if ($type === 'checkout.session.completed') {
            try { stripe_delayed_started($o, $obj); } catch (RuntimeException $ex) { return 500; } // Stripe retries
        }
        else {
            q('UPDATE {orders} SET expires_at = ? WHERE id = ? AND status = ?', [now(), $o['id'], 'pending_payment']);
            expire_orders();
        }
        return 200;
    }
    if (in_array($type, ['checkout.session.completed', 'checkout.session.async_payment_succeeded'], true) && ($obj['payment_status'] ?? '') === 'paid') {
        $orderId = (int)($obj['client_reference_id'] ?? 0);
        $o = $orderId ? get_order($orderId) : null;
        if (!$o) return 200;
        $matches = (int)($obj['amount_total'] ?? -1) === (int)$o['total'] && strtolower((string)($obj['currency'] ?? '')) === strtolower($o['currency']);
        if (!$matches) {
            log_debug("stripe webhook amount mismatch booking $orderId");
            notify_staff('payment', 'Payment mismatch on booking ' . $o['reference'], 'Stripe amount did not match the booking total. Not confirmed.', '/admin/orders/' . $orderId);
            return 200;
        }
        // The payment must be for the checkout session this booking started, not any session that names the booking.
        if (in_array($o['status'], ['pending_payment', 'expired'], true) && (string)$o['stripe_session_id'] !== (string)($obj['id'] ?? '')) {
            notify_staff('payment', 'Unmatched card payment for booking ' . $o['reference'], 'Stripe reported a paid checkout that this booking did not start. Not confirmed. Check Stripe.', '/admin/orders/' . $orderId);
            return 200;
        }
        if (in_array($o['status'], ['pending_payment', 'expired'], true)) {
            mark_paid($orderId, 'stripe');
        } elseif ($o['status'] === 'paid' && $o['stripe_session_id'] !== ($obj['id'] ?? '')) {
            notify_staff('payment', 'Possible double payment on booking ' . $o['reference'], 'A second card payment arrived for a booking that is already paid. Check Stripe and refund one.', '/admin/orders/' . $orderId);
        } elseif (in_array($o['status'], ['cancelled', 'rejected'], true)) {
            notify_staff('payment', 'Payment received for closed booking ' . $o['reference'], 'Refund the buyer from the booking page.', '/admin/orders/' . $orderId);
        }
    }
    return 200;
}
