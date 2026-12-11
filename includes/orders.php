<?php
declare(strict_types=1);

namespace Gatecraft;

use WP_User, WP_Error, WP_Session_Tokens, WP_CLI, RuntimeException, Throwable, Exception, DateTime, DateTimeImmutable, ZipArchive;

if (!defined('ABSPATH')) exit;

/**
 * Price a basket against what is on sale. Throws UserError on invalid selections.
 * $qty: [category_id => quantity]. Returns lines, subtotal, discount, total, requires_approval.
 */
function quote_order(array $event, array $qty, string $code, string $email, bool $lock = false): array
{
    $offer = [];
    foreach (event_offer($event) as $c) $offer[(int)$c['id']] = $c;
    // One line per category: the same category sent twice ("5" and "05", say) must not be checked twice on its own.
    $norm = [];
    foreach ($qty as $k => $v) {
        $k = (string)$k;
        if (!preg_match('/^[1-9][0-9]{0,9}$/', $k)) fail('One of the selected tickets is no longer available.');
        $n = is_scalar($v) && preg_match('/^\s*[0-9]{1,6}\s*$/', (string)$v) ? (int)$v : 0;
        if ($n > 0) $norm[(int)$k] = ($norm[(int)$k] ?? 0) + $n;
    }
    $qty = $norm;
    if (!$qty) fail('Choose at least one ticket.');

    $lines = []; $count = 0; $approval = false;
    foreach ($qty as $catId => $q) {
        $c = $offer[(int)$catId] ?? null;
        if (!$c) fail('One of the selected tickets is no longer available.');
        if ($c['state'] === 'sold_out') fail($c['name'] . ' is sold out.');
        if ($c['state'] !== 'on_sale') fail($c['name'] . ' is not on sale right now.');
        if ($q > $c['available']) fail('Only ' . plural($c['available'], 'ticket') . ' left for ' . $c['name'] . '.');
        if ($q < (int)$c['min_per_order']) fail($c['name'] . ': minimum ' . (int)$c['min_per_order'] . ' per booking.');
        if ($c['max_per_order'] !== null && $q > (int)$c['max_per_order']) fail($c['name'] . ': maximum ' . (int)$c['max_per_order'] . ' per booking.');
        $lines[] = ['category_id' => (int)$c['id'], 'tier_id' => (int)$c['tier']['id'], 'qty' => $q, 'unit_price' => (int)$c['tier']['price'],
                    'name' => $c['name'], 'tier_name' => $c['tier']['name']];
        $count += $q;
        $approval = $approval || (bool)addon_filter('gatecraft_category_needs_approval', false, [$c], true);
    }
    if ($event['max_per_order'] !== null && $count > (int)$event['max_per_order']) fail('You can buy up to ' . (int)$event['max_per_order'] . ' tickets per booking.');
    $cap = event_cap($event);
    if ($cap !== null) {
        $left = max(0, $cap - held_counts((int)$event['id'])['total']);
        if ($count > $left) fail($left > 0 ? 'Only ' . plural($left, 'ticket') . ' left for this event.' : 'This event is sold out.');
    }

    $subtotal = array_sum(array_map(fn($l) => $l['qty'] * $l['unit_price'], $lines));
    $disc = discount_choose((int)$event['id'], $lines, $code, strtolower($email), $lock);
    return [
        'lines' => $lines, 'count' => $count, 'subtotal' => $subtotal,
        'discount' => $disc['discount'], 'discount_amount' => $disc['amount'], 'code_error' => $disc['code_error'],
        'requires_approval' => $approval,
    ] + (function (int $net) {
        $t = tax_compute($net);
        return ['net' => $net, 'total' => $t['total'], 'tax' => $t];
    })(max(0, $subtotal - $disc['amount']));
}

function validate_buyer(array $b): array
{
    $name = mb_substr(trim((string)($b['name'] ?? '')), 0, 120);
    $email = strtolower(trim((string)($b['email'] ?? '')));
    $phone = trim((string)($b['phone'] ?? ''));
    if ($name === '' || preg_match('/[\x00-\x1f<>]/', $name)) fail('Please enter your full name.');
    // Names appear in emails we send, so keep links and addresses out of them.
    if (preg_match('#://|www\.|@|\.(com|net|org|io|ru|cn|xyz|top|link)\b#i', $name)) fail('Please enter your name only.');
    if (strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL)) fail('Please enter a valid email address.');
    if (setting('phone_mode') === 'hidden') $phone = '';
    if ($phone === '' && setting('phone_mode') === 'required') fail('Please enter your phone number.');
    if ($phone !== '' && !preg_match('/^[0-9+()\-\s]{6,40}$/', $phone)) fail('Please enter a valid phone number.');
    return ['name' => $name, 'email' => $email, 'phone' => $phone ?: null];
}

function new_reference(): string
{
    do { $r = random_code(8); } while (qv('SELECT 1 FROM {orders} WHERE reference = ?', [$r]));
    return $r;
}

/** Creates the order and reserves stock. Returns the order row. */
function create_order(int $eventId, array $qty, array $buyerIn, array $answersIn, string $code, ?array $user, string $payWith = '', bool $agreed = true): array
{
    $buyer = validate_buyer($buyerIn) + ['billing' => (array)addon_filter('gatecraft_buyer_billing', ['company' => null, 'tax_id' => null, 'address' => null], [$buyerIn], true)];
    if ($user) $buyer['email'] = strtolower($user['email']); // signed-in buyers use their verified email
    if (setting_on('require_terms') && !$agreed) fail('Please agree to the terms to continue.');
    $catIds = array_map('intval', array_keys(array_filter(array_map('intval', $qty), fn($q) => $q > 0)));
    // Checkout questions come from add-ons. They validate the input and return [['q' => label, 'a' => answer], ...].
    $answers = (array)addon_filter('gatecraft_checkout_answers', [], [$eventId, $answersIn, $catIds], true);
    $evRow = q1('SELECT * FROM {events} WHERE id = ?', [$eventId]);
    $options = $evRow ? event_payment_options($evRow) : [];
    $opt = $options[$payWith] ?? (count($options) === 1 ? reset($options) : null);
    $mode = $opt ? (in_array($opt['key'], ['stripe', 'paypal', 'razorpay'], true) ? $opt['key'] : 'offline') : 'offline';

    $ipHash = PHP_SAPI === 'cli' ? null : substr(hash_hmac('sha256', 'order-ip|' . ip_bucket(client_ip()), app_key()), 0, 16);
    // The sales channel the booking came through. The free plugin has none of its own: an add-on returns the id of one
    // of this event's tracking links (Gatecraft Pro), or null.
    $channel = addon_filter('gatecraft_order_channel', null, [$eventId]);
    $channelId = is_int($channel) && $channel > 0 ? $channel : null;
    $holdLimitHit = false;
    $orderId = tx(function () use ($eventId, $qty, $buyer, $answers, $code, $user, $mode, $opt, $options, $ipHash, $channelId, &$holdLimitHit) {
        // Locking the event row serialises checkouts per event, so capacity checks cannot race.
        $event = q1('SELECT * FROM {events} WHERE id = ? FOR UPDATE', [$eventId]);
        if (!$event || $event['status'] !== 'published') fail('This event is not available.');
        if ($event['starts_at'] <= now()) fail('Ticket sales for this event have closed.');

        // Limit open (unpaid or unapproved) orders per email, so one person cannot hold the whole event. Only bookings
        // from this visitor count (same connection, or same signed-in account): bookings someone else made with this
        // email cannot lock its owner out, and the message reveals nothing about bookings made elsewhere.
        $open = (int)qv("SELECT COUNT(*) FROM {orders} WHERE event_id = ? AND buyer_email = ? AND status IN ('awaiting_approval','pending_payment') AND expires_at > ?
                         AND (ip_hash = ? OR user_id = ? OR customer_id = ?)", [$eventId, $buyer['email'], now(), $ipHash, ($user['id'] ?? 0) ?: -1, ($user['customer_id'] ?? 0) ?: -1]);
        if ($open >= 2) fail('You already have open bookings for this event. Complete or cancel them first, or wait for them to expire.');
        // And per network address (hashed, never stored as an address), so changing the email does not let one person hold every seat.
        $openByIp = (int)qv("SELECT COUNT(*) FROM {orders} WHERE event_id = ? AND ip_hash = ? AND status IN ('awaiting_approval','pending_payment') AND expires_at > ?", [$eventId, $ipHash, now()]);
        if ($openByIp >= 5) fail('There are already several unpaid bookings for this event from your connection. Complete one of them, or wait for them to expire.');
        $quote = quote_order($event, $qty, $code, $buyer['email'], true);
        if ($quote['code_error']) fail($quote['code_error']);
        // Unpaid bookings together may hold only part of the event, so many connections cannot hold a paid event without
        // paying. Free bookings (their email link) and approval requests are left out: a popular free event fills with
        // people confirming a few minutes later, and staff see and answer requests. Under the event lock, so it cannot race.
        if ($quote['total'] > 0 && !$quote['requires_approval'] && unpaid_hold_over_limit($event, (int)$quote['count'])) { $holdLimitHit = true; return 0; }

        // A paid order needs a payment method. A free one, or an approval request for free tickets, does not.
        if ($quote['total'] > 0 && !$opt) fail($options ? 'Choose how you want to pay.' : 'Payment is not available for this event yet. Please contact the organiser.');
        // Stripe refuses charges below a minimum for each currency (50 yen, 0.50 euro, 0.30 pound...). Say so here,
        // before seats are held, instead of failing on Stripe's page.
        // The booking is in the event's currency, read here under the lock, and every later step uses the booking's.
        $cur = event_currency($event);
        $minCard = stripe_minimum($cur);
        if ($mode === 'stripe' && $quote['total'] > 0 && $minCard !== null && $quote['total'] < $minCard) {
            fail(sprintf('Card payment needs at least %s. Add a ticket, or choose another way to pay.', money($minCard, $cur)));
        }
        if ($mode === 'paypal' && $quote['total'] > 0 && paypal_amount($quote['total'], $cur) === null) {
            fail('PayPal cannot take this amount in this currency. Please choose another way to pay.');
        }
        if ($mode === 'razorpay' && $quote['total'] > 0 && $quote['total'] < RAZORPAY_MIN) fail('Razorpay needs at least ₹1.00. Add a ticket, or choose another way to pay.');
        if ($quote['requires_approval']) {
            $status = 'awaiting_approval';
            $expires = ldate('Y-m-d H:i:s', lstrtotime('+' . setting_int('approval_hold_days', 1, 60) . ' days'));
            $method = $quote['total'] === 0 ? 'free' : $mode;
        } elseif ($quote['total'] === 0) {
            $status = 'pending_payment'; // flipped to paid right after commit
            $expires = ldate('Y-m-d H:i:s', lstrtotime('+1 hour'));
            $method = 'free';
        } else {
            $status = 'pending_payment';
            $hold = in_array($mode, ['stripe', 'paypal', 'razorpay'], true) ? '+' . setting_int('hold_minutes', 10, 120) . ' minutes' : '+' . setting_int('offline_hold_hours', 1, 336) . ' hours';
            $expires = ldate('Y-m-d H:i:s', lstrtotime($hold));
            $method = $mode;
        }

        $tax = $quote['tax'];
        q('INSERT INTO {orders} (reference, public_token, event_id, user_id, customer_id, buyer_name, buyer_email, buyer_phone, subtotal, discount_amount, total,
           currency, discount_id, status, answers, expires_at, payment_method, pay_option, pay_instructions, ip_hash,
           tax_mode, tax_rate, tax_label, tax_amount, buyer_company, buyer_tax_id, buyer_address, language, channel_id, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)', [
            new_reference(), bin2hex(random_bytes(32)), $eventId, ($user['id'] ?? 0) ?: null, ($user['customer_id'] ?? 0) ?: null, $buyer['name'], $buyer['email'], $buyer['phone'],
            $quote['subtotal'], $quote['discount_amount'], $quote['total'], $cur, $quote['discount']['id'] ?? null,
            $status, $answers ? wp_json_encode($answers, JSON_UNESCAPED_UNICODE) : null, $expires, $method,
            $method === 'offline' ? $opt['name'] : null, $method === 'offline' ? $opt['instructions'] : null, $ipHash,
            $tax['mode'] === 'none' ? null : $tax['mode'], $tax['rate'], $tax['label'], $tax['amount'],
            $buyer['billing']['company'], $buyer['billing']['tax_id'], $buyer['billing']['address'], current_language(), $channelId, now(),
        ]);
        $id = (int)db_insert_id();
        foreach ($quote['lines'] as $l) q('INSERT INTO {order_items} (order_id, category_id, tier_id, qty, unit_price) VALUES (?,?,?,?,?)', [$id, $l['category_id'], $l['tier_id'], $l['qty'], $l['unit_price']]);
        return $id;
    });
    if ($holdLimitHit) {
        unpaid_hold_alert($eventId);
        fail('Many tickets for this event are waiting for payment right now. Please try again in a few minutes.');
    }

    $o = get_order($orderId);
    if ($o['status'] === 'awaiting_approval') {
        email_order($orderId, 'approval_pending');
        notify_staff('approval', 'Approval needed: ' . $o['reference'], $o['buyer_name'] . ' requested tickets for ' . $o['event_title'], '/admin/approvals');
        check_capacity_alert((int)$o['event_id']);
    } elseif ($o['payment_method'] === 'free') {
        // Free tickets go out once the buyer opens a link sent to the address, so a script cannot claim every free place
        // with made-up addresses. A signed-in buyer booking with their own address has shown it is theirs already.
        if (free_booking_needs_confirm($o, $user)) email_order($orderId, 'confirm_email');
        else mark_paid($orderId, 'free');
    } elseif ($o['payment_method'] === 'offline') {
        email_order($orderId, 'payment_pending');
        notify_staff('bank', 'Payment to confirm: ' . ($o['pay_option'] ?: 'offline') . ', booking ' . $o['reference'], $o['buyer_name'] . ', ' . money((int)$o['total'], $o['currency']) . ', ' . $o['event_title'], '/admin/orders/' . $orderId);
        check_capacity_alert((int)$o['event_id']);
    }
    return get_order($orderId);
}

/**
 * True when $add more places would take unpaid paid bookings (waiting for a card, PayPal, Razorpay or offline payment) past the share of the
 * event set under Settings, Security. Only while high-demand protection is off for the event: with it on, a real sales rush
 * with many card checkouts at once is let through. Small events keep at least 10 places for unpaid bookings.
 */
function unpaid_hold_over_limit(array $event, int $add): bool
{
    $pct = setting_int('unpaid_hold_percent', 10, 100);
    if ($pct >= 100 || bot_check_on($event)) return false;
    $places = event_cap($event) ?? (int)qv('SELECT COALESCE(SUM(capacity),0) FROM {ticket_categories} WHERE event_id = ? AND is_active = 1', [$event['id']]);
    if ($places <= 0) return false;
    $unpaid = (int)qv("SELECT COALESCE(SUM(oi.qty),0) FROM {order_items} oi JOIN {orders} o ON o.id = oi.order_id
                       WHERE o.event_id = ? AND o.status = 'pending_payment' AND o.payment_method <> 'free' AND o.expires_at > ?", [$event['id'], now()]);
    return $unpaid + $add > max(10, (int)ceil($places * $pct / 100));
}

/** Tells staff, at most once an hour per event, that bookings were refused because too many places wait for payment. */
function unpaid_hold_alert(int $eventId): void
{
    $key = 'gatecraft_hold_limit_' . $eventId;
    if (get_transient($key)) return;
    set_transient($key, 1, HOUR_IN_SECONDS);
    // The link opens the event; the text has no event title in it, so it translates as one sentence.
    notify_staff('capacity', 'Bookings refused: too many unpaid places', 'Many places for this event are held by bookings that are not paid yet, so new bookings were refused for now. If this is a real sales rush, switch on high-demand protection for the event. If not, someone may be holding tickets without paying.', '/admin/events/' . $eventId);
}

function free_booking_needs_confirm(array $o, ?array $user): bool
{
    if (!setting_on('free_email_confirm')) return false;
    return !($user && strtolower((string)$user['email']) === strtolower((string)$o['buyer_email']));
}

/** The secret part of the link that confirms a free booking. Not derivable from the booking page address. */
function free_confirm_code(array $o, ?string $key = null): string
{
    return substr(hash_hmac('sha256', 'free-confirm|' . $o['id'] . '|' . $o['public_token'], $key ?? app_key()), 0, 32);
}

/** True when $code is the confirm code for $o, made with the current key or the one it replaced (emails sent before). */
function free_confirm_ok(array $o, string $code): bool
{
    return $code !== '' && (bool)array_filter(app_keys(), fn($k) => hash_equals(free_confirm_code($o, $k), $code));
}

function free_confirm_url(array $o): string
{
    return url('/order/' . $o['public_token'] . '/confirm', ['c' => free_confirm_code($o)]);
}

/** True while a free booking waits for its email link. */
function awaiting_email_confirm(array $o): bool
{
    return $o['status'] === 'pending_payment' && $o['payment_method'] === 'free';
}

/** A booking with its event and venue. $localise shows the event title in the booking's language (order_localise()); staff screens pass false. */
function get_order(int $id, bool $localise = true): ?array
{
    $o = q1('SELECT o.*, e.title AS event_title, e.language AS event_language, e.slug AS event_slug, e.starts_at, e.timezone, e.ends_at, e.doors_at, e.venue_id,
               v.name AS venue_name, v.address AS venue_address, v.city AS venue_city, v.map_url AS venue_map
               FROM {orders} o JOIN {events} e ON e.id = o.event_id LEFT JOIN {venues} v ON v.id = e.venue_id WHERE o.id = ?', [$id]);
    return $o && $localise ? order_localise($o) : $o;
}

function get_order_by_token(string $token): ?array
{
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) return null;
    $id = qv('SELECT id FROM {orders} WHERE public_token = ?', [$token]);
    return $id ? get_order((int)$id) : null;
}

function order_items(int $orderId): array
{
    return category_localise(q('SELECT oi.*, c.name AS category_name, t.name AS tier_name FROM {order_items} oi
              JOIN {ticket_categories} c ON c.id = oi.category_id JOIN {ticket_tiers} t ON t.id = oi.tier_id WHERE oi.order_id = ? ORDER BY oi.id', [$orderId])->fetchAll());
}

function order_tickets(int $orderId): array
{
    return category_localise(q('SELECT tk.*, c.name AS category_name, t.name AS tier_name FROM {tickets} tk
              JOIN {ticket_categories} c ON c.id = tk.category_id JOIN {ticket_tiers} t ON t.id = tk.tier_id WHERE tk.order_id = ? ORDER BY tk.id', [$orderId])->fetchAll());
}

function order_link(array $o): string
{
    return url('/order/' . $o['public_token']);
}

// ---------------------------------------------------------------- private order address
// Links in emails carry the order's secret token. Opening one stores the token in a private cookie and moves the buyer
// to /order/view/<handle>, so the address the theme and its analytics scripts can see never holds the token. The handle
// is useless without the cookie. The cookie remembers the last 5 orders, ends with the browser session, and each
// entry is refused after 1 hour without a visit, or 12 hours after the email link opened it: the email link opens it again.

const GATECRAFT_ORDER_COOKIE = 'gatecraft_orders';
const GATECRAFT_ORDER_VIEW_TTL = 3600;
const GATECRAFT_ORDER_VIEW_MAX = 12 * 3600;

/** A Secure cookie needs HTTPS (or localhost, for testing). Plain-HTTP sites keep the token address. */
function order_view_enabled(): bool
{
    return is_ssl() || in_array((string)wp_parse_url(home_url('/'), PHP_URL_HOST), ['localhost', '127.0.0.1', '::1', '[::1]'], true);
}

function order_view_handle(string $token): string
{
    return substr(hash_hmac('sha256', 'order-view|' . $token, app_key()), 0, 16);
}

/** The valid entries of the cookie, newest first: [['t' => token, 'c' => confirm code, 'at' => last visit, 'f' => opened from the email], ...]. */
function order_view_entries(?array $set = null): array
{
    static $entries = null;
    if ($set !== null) return $entries = $set;
    if ($entries !== null) return $entries;
    $raw = isset($_COOKIE[GATECRAFT_ORDER_COOKIE]) && is_string($_COOKIE[GATECRAFT_ORDER_COOKIE]) ? sanitize_text_field(wp_unslash($_COOKIE[GATECRAFT_ORDER_COOKIE])) : '';
    $bin = $raw !== '' ? base64_decode(strtr($raw, '-_', '+/'), true) : false;
    $list = $bin ? json_decode((string)decrypt_secret($bin, false), true) : null;
    $now = time();
    return $entries = array_values(array_filter(is_array($list) ? $list : [], fn($e) => is_array($e)
        && is_string($e['t'] ?? null) && preg_match('/^[a-f0-9]{64}$/', $e['t'])
        && is_string($e['c'] ?? null) && preg_match('/^[a-f0-9]{0,32}$/', $e['c'])
        && is_int($e['at'] ?? null) && $e['at'] <= $now + 60 && $now - $e['at'] <= GATECRAFT_ORDER_VIEW_TTL
        && is_int($e['f'] ?? $e['at']) && ($e['f'] ?? $e['at']) <= $e['at'] && $now - ($e['f'] ?? $e['at']) <= GATECRAFT_ORDER_VIEW_MAX)); // no 'f': set before WF.2026.1.4.2
}

/** Remember an order in the cookie (moving it to the front) and return its view address. $renew keeps the time the email link opened it. */
function order_view_remember(string $token, string $code = '', bool $renew = false): string
{
    $old = array_values(array_filter(order_view_entries(), fn($e) => $e['t'] === $token))[0] ?? null;
    $list = array_slice(array_merge([['t' => $token, 'c' => $code !== '' ? $code : (string)($old['c'] ?? ''), 'at' => time(), 'f' => $renew && $old ? (int)($old['f'] ?? $old['at']) : time()]],
        array_filter(order_view_entries(), fn($e) => $e['t'] !== $token)), 0, 5);
    order_view_entries($list);
    if (!headers_sent()) {
        setcookie(GATECRAFT_ORDER_COOKIE, rtrim(strtr(base64_encode(encrypt_secret((string)wp_json_encode($list))), '+/', '-_'), '='), [
            'expires' => 0, 'path' => (string)wp_parse_url(map_url('/order'), PHP_URL_PATH), 'secure' => true, 'httponly' => true, 'samesite' => 'Lax',
        ]);
    }
    return '/order/view/' . order_view_handle($token);
}

/** The address for an order page: the view address when this browser holds the order, otherwise the token address. */
function order_path(string $token, string $rest = ''): string
{
    foreach (order_view_entries() as $e) if ($e['t'] === $token) return '/order/view/' . order_view_handle($token) . $rest;
    return '/order/' . $token . $rest;
}

/** Find the cookie entry for a view handle, or for a signed-in buyer one of their own orders. */
function order_view_find(string $handle): ?array
{
    foreach (order_view_entries() as $e) if (hash_equals(order_view_handle($e['t']), $handle)) return $e;
    $u = current_buyer();
    if ($u) {
        foreach (q('SELECT public_token FROM {orders} WHERE user_id = ? OR customer_id = ?', [$u['id'] ?: -1, $u['customer_id'] ?: -1])->fetchAll() as $r) {
            if (hash_equals(order_view_handle($r['public_token']), $handle)) return ['t' => $r['public_token'], 'c' => '', 'at' => time()];
        }
    }
    return null;
}

/**
 * Map /order/view/<handle>[/rest] to /order/<token>[/rest] for dispatch, so every existing handler and check applies.
 * Without a matching cookie entry the page asks the buyer to open the email link again, and shows nothing else.
 */
function order_view_route(string $path): string
{
    if (!preg_match('#^/order/view/([a-f0-9]{16})(/.*)?$#', '/' . trim($path, '/'), $m)) return $path;
    $e = order_view_find($m[1]);
    if (!$e) abort(404, 'For your security, open the link in your order email again.');
    if (!in_array($e['t'], array_column(order_view_entries(), 't'), true)) order_view_entries([$e, ...order_view_entries()]); // signed-in buyer
    else order_view_remember($e['t'], '', true); // each visit renews the hour (up to 12 hours), so a buyer browsing their order is not sent back to the email
    $GLOBALS['gatecraft_order_view'] = $e + ['path' => '/' . trim($path, '/')];
    return '/order/' . $e['t'] . ($m[2] ?? '');
}

// ---------------------------------------------------------------- private ticket and transfer addresses
// The new holder's ticket page /t/<token> and a transfer link /transfer/<token> work like booking links: opening one keeps
// the token in a private cookie for that path and moves to /t/view/<handle> or /transfer/view/<handle>. The page is the
// holder's ticket, so it stays open on that device for 30 days after the last visit; a transfer link for 1 hour, in that
// browser session. The links in emails and messages open them again on any device.

const GATECRAFT_PRIVATE_VIEWS = [
    't' => ['cookie' => 'gatecraft_tickets', 'ttl' => 30 * 86400, 'keep' => true],
    'transfer' => ['cookie' => 'gatecraft_transfers', 'ttl' => 3600, 'keep' => false],
];

function private_view_handle(string $kind, string $token): string
{
    return substr(hash_hmac('sha256', $kind . '-view|' . $token, app_key()), 0, 16);
}

/** The tokens this browser holds for $kind ('t' or 'transfer'), newest first: [['t' => token, 'at' => last visit], ...]. */
function private_view_entries(string $kind, ?array $set = null): array
{
    static $cache = [];
    if ($set !== null) return $cache[$kind] = $set;
    if (isset($cache[$kind])) return $cache[$kind];
    $v = GATECRAFT_PRIVATE_VIEWS[$kind];
    $raw = isset($_COOKIE[$v['cookie']]) && is_string($_COOKIE[$v['cookie']]) ? sanitize_text_field(wp_unslash($_COOKIE[$v['cookie']])) : '';
    $bin = $raw !== '' ? base64_decode(strtr($raw, '-_', '+/'), true) : false;
    $list = $bin ? json_decode((string)decrypt_secret($bin, false), true) : null;
    $now = time();
    return $cache[$kind] = array_values(array_filter(is_array($list) ? $list : [], fn($e) => is_array($e)
        && is_string($e['t'] ?? null) && preg_match('/^[a-f0-9]{64}$/', $e['t'])
        && is_int($e['at'] ?? null) && $e['at'] <= $now + 60 && $now - $e['at'] <= $v['ttl']));
}

/** Remember a token in the cookie (moving it to the front) and return its view address. */
function private_view_remember(string $kind, string $token): string
{
    $v = GATECRAFT_PRIVATE_VIEWS[$kind];
    $list = array_slice(array_merge([['t' => $token, 'at' => time()]], array_filter(private_view_entries($kind), fn($e) => $e['t'] !== $token)), 0, 5);
    private_view_entries($kind, $list);
    if (!headers_sent()) {
        setcookie($v['cookie'], rtrim(strtr(base64_encode(encrypt_secret((string)wp_json_encode($list))), '+/', '-_'), '='), [
            'expires' => $v['keep'] ? time() + $v['ttl'] : 0, 'path' => (string)wp_parse_url(map_url('/' . $kind), PHP_URL_PATH), 'secure' => true, 'httponly' => true, 'samesite' => 'Lax',
        ]);
    }
    return '/' . $kind . '/view/' . private_view_handle($kind, $token);
}

/** The address for a holder or transfer page: the view address when this browser holds the token, otherwise the token address. */
function private_view_path(string $kind, string $token, string $rest = ''): string
{
    foreach (private_view_entries($kind) as $e) if ($e['t'] === $token) return '/' . $kind . '/view/' . private_view_handle($kind, $token) . $rest;
    return '/' . $kind . '/' . $token . $rest;
}

/** Map /t/view/<handle>[/rest] and /transfer/view/<handle>[/rest] to the token address for dispatch, like order_view_route(). */
function private_view_route(string $path): string
{
    if (!preg_match('#^/(t|transfer)/view/([a-f0-9]{16})(/.*)?$#', '/' . trim($path, '/'), $m)) return $path;
    foreach (private_view_entries($m[1]) as $e) {
        if (!hash_equals(private_view_handle($m[1], $e['t']), $m[2])) continue;
        private_view_remember($m[1], $e['t']); // each visit renews the time
        $GLOBALS['gatecraft_private_view'] = ['path' => '/' . trim($path, '/')];
        return '/' . $m[1] . '/' . $e['t'] . ($m[3] ?? '');
    }
    abort(404, $m[1] === 't' ? 'For your security, open your ticket again with the link in the email we sent you.' : 'For your security, open the transfer link you were sent again.');
}

/** Headers and head tags for pages that show an order: never cached, never indexed, no referrer. */
function private_page(): void
{
    if (!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE', true); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- the shared constant page cache plugins read
    if (!headers_sent()) {
        nocache_headers();
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private');
        header('Vary: Cookie');
        header('Referrer-Policy: no-referrer');
        header('X-Robots-Tag: noindex, nofollow');
    }
    add_filter('wp_robots', 'wp_robots_no_robots');
    add_action('wp_head', fn() => print('<meta name="referrer" content="no-referrer">' . "\n"), 1);
}

/** True if the items of an order still fit, ignoring this order's own hold. Call inside a transaction holding the event lock. */
function order_still_fits(array $order): bool
{
    $event = q1('SELECT * FROM {events} WHERE id = ?', [$order['event_id']]);
    $held = held_counts((int)$order['event_id']);
    $self = q('SELECT category_id, tier_id, qty FROM {order_items} WHERE order_id = ?', [$order['id']])->fetchAll();
    $selfHeld = $order['status'] === 'paid' || $order['expires_at'] > now();
    $cap = event_cap($event);
    $total = array_sum(array_column($self, 'qty'));
    foreach ($self as $it) {
        $cat = q1('SELECT capacity FROM {ticket_categories} WHERE id = ?', [$it['category_id']]);
        $tier = q1('SELECT quantity FROM {ticket_tiers} WHERE id = ?', [$it['tier_id']]);
        $catHeld = ($held['cat'][$it['category_id']] ?? 0) - ($selfHeld ? $it['qty'] : 0);
        $tierHeld = ($held['tier'][$it['tier_id']] ?? 0) - ($selfHeld ? $it['qty'] : 0);
        if ($catHeld + $it['qty'] > (int)$cat['capacity']) return false;
        if ($tier['quantity'] !== null && $tierHeld + $it['qty'] > (int)$tier['quantity']) return false;
    }
    if ($cap !== null && $held['total'] - ($selfHeld ? $total : 0) + $total > $cap) return false;
    return true;
}

/** Idempotent: confirms the order, issues one ticket per seat, emails the buyer. */
function mark_paid(int $orderId, string $method, ?int $actorId = null, bool $force = false): bool
{
    $result = tx(function () use ($orderId, $method, $force) {
        $o = q1('SELECT * FROM {orders} WHERE id = ? FOR UPDATE', [$orderId]);
        if (!$o || $o['status'] === 'paid') return false;
        $allowed = $o['status'] === 'pending_payment' || ($o['status'] === 'expired' && in_array($method, ['stripe', 'paypal', 'razorpay', 'offline'], true));
        if (!$allowed) fail('This booking cannot be marked as paid from its current status.');
        q('SELECT id FROM {events} WHERE id = ? FOR UPDATE', [$o['event_id']]);
        $overflow = false;
        if ($o['expires_at'] <= now() || $o['status'] === 'expired') {
            if (!order_still_fits($o)) {
                // Stripe, PayPal or Razorpay already took the money: confirm and warn staff. Manual confirmations must not oversell.
                if (!in_array($method, ['stripe', 'paypal', 'razorpay'], true) && !$force) fail('The hold on this booking expired and there is no longer enough capacity. Increase capacity first.');
                $overflow = true;
            }
        }
        q("UPDATE {orders} SET status = 'paid', paid_at = ?, payment_method = ?, expires_at = NULL WHERE id = ?", [now(), $method, $orderId]);
        do_action('gatecraft_order_paid_tx', $orderId); // inside the transaction, e.g. for an invoice number
        issue_tickets($orderId);
        return ['overflow' => $overflow, 'ref' => $o['reference']];
    });
    if ($result === false) return false;
    if ($actorId !== null) audit('order.mark_paid', 'order', $orderId, ['method' => $method]);
    contact_refresh((string)qv('SELECT buyer_email FROM {orders} WHERE id = ?', [$orderId]));
    addon_action('gatecraft_order_paid', [$orderId]);
    email_order($orderId, 'tickets');
    if ($result['overflow']) notify_staff('payment', 'Capacity exceeded by booking ' . $result['ref'], 'Payment arrived after the hold expired. Check capacity for this event.', '/admin/orders/' . $orderId);
    elseif ($method !== 'free') notify_staff('paid', 'Paid booking ' . $result['ref'], 'Payment received (' . ($method === 'stripe' ? 'card' : ($method === 'paypal' ? 'PayPal' : ($method === 'razorpay' ? 'Razorpay' : 'confirmed by staff'))) . ').', '/admin/orders/' . $orderId);
    check_capacity_alert((int)qv('SELECT event_id FROM {orders} WHERE id = ?', [$orderId]));
    return true;
}

/** One ticket per seat of an order. Call inside the transaction that confirms it. */
function issue_tickets(int $orderId): void
{
    $items = q('SELECT category_id, tier_id, qty FROM {order_items} WHERE order_id = ?', [$orderId])->fetchAll();
    foreach ($items as $it) {
        for ($i = 0; $i < (int)$it['qty']; $i++) {
            for ($try = 0; ; $try++) {
                try { q('INSERT INTO {tickets} (order_id, category_id, tier_id, code, created_at) VALUES (?,?,?,?,?)', [$orderId, $it['category_id'], $it['tier_id'], random_code(16), now()]); break; }
                catch (DbError $ex) { if ($try >= 3 || $ex->getCode() !== 1062) throw $ex; } // 1062: duplicate code, try another
            }
        }
    }
}

/** The valid tickets of a booking that were passed on to someone else: cancelling or refunding the booking voids them too. */
function order_transferred_tickets(int $orderId): array
{
    return q("SELECT id, holder_name, holder_email, holder_token FROM {tickets} WHERE order_id = ? AND status = 'valid' AND holder_token IS NOT NULL ORDER BY id", [$orderId])->fetchAll();
}

/** Staff must confirm voiding tickets that now belong to someone else ($confirmed), never only in the browser. */
function transferred_void_check(int $orderId, bool $confirmed): array
{
    $moved = order_transferred_tickets($orderId);
    if ($moved && !$confirmed) fail('Tickets of this booking were transferred to someone else and would stop working too. Tick the box to confirm, then try again.');
    return $moved;
}

/** Tell the new holders of transferred tickets that their ticket was voided, in the booking's language. */
function email_transferred_void(int $orderId, array $moved): void
{
    $o = $moved ? get_order($orderId) : null;
    if (!$o) return;
    foreach ($moved as $t) {
        if (!is_email((string)$t['holder_email'])) continue;
        with_language(language_valid($o['language'] ?? null) ? $o['language'] : null, fn() => queue_template_email((string)$t['holder_email'], (string)$t['holder_name'], 'ticket_voided',
            ['holder_name' => (string)$t['holder_name'] !== '' ? (string)$t['holder_name'] : t('Ticket holder'), 'event_title' => $o['event_title'], 'event_date' => fmt_dt($o['starts_at'], $o)],
            url('/t/' . $t['holder_token']), null, false, ['_in_language' => 1]));
    }
}

/** $voidTransferred: staff confirmed that tickets passed on to someone else are voided too (transferred_void_check()). */
function cancel_order(int $orderId, string $reason = '', bool $notify = true, bool $voidTransferred = false): void
{
    $moved = [];
    tx(function () use ($orderId, $reason, $voidTransferred, &$moved) {
        $o = q1('SELECT * FROM {orders} WHERE id = ? FOR UPDATE', [$orderId]);
        if (!$o || !in_array($o['status'], ['awaiting_approval', 'pending_payment', 'paid'], true)) fail('This booking cannot be cancelled.');
        $moved = transferred_void_check($orderId, $voidTransferred);
        // A card payment taken through Stripe has to go back to the buyer, so it is refunded rather than cancelled.
        if ($o['status'] === 'paid' && $o['payment_method'] === 'paypal' && (int)$o['total'] > 0) fail('This booking was paid with PayPal. Use Refund so the money goes back to the buyer.');
        if ($o['status'] === 'paid' && $o['payment_method'] === 'razorpay' && (int)$o['total'] > 0) fail('This booking was paid with Razorpay. Use Refund so the money goes back to the buyer.');
        if ($o['status'] === 'paid' && $o['payment_method'] === 'stripe' && (int)$o['total'] > 0) fail('This booking was paid by card. Use Refund so the money goes back to the buyer.');
        q("UPDATE {orders} SET status = 'cancelled', decision_note = ?, closed_at = ? WHERE id = ?", [mb_substr($reason, 0, 500) ?: null, now(), $orderId]);
        q("UPDATE {tickets} SET status = 'void' WHERE order_id = ?", [$orderId]);
    });
    audit('order.cancel', 'order', $orderId, ['reason' => $reason] + ($moved ? ['transferred_voided' => count($moved)] : []));
    contact_refresh((string)qv('SELECT buyer_email FROM {orders} WHERE id = ?', [$orderId]));
    if ($notify) email_order($orderId, 'cancelled');
    email_transferred_void($orderId, $moved);
}

function refund_order(int $orderId, string $reason = '', bool $voidTransferred = false): void
{
    $o = get_order($orderId);
    if (!$o || $o['status'] !== 'paid') fail('Only confirmed bookings can be refunded.');
    transferred_void_check($orderId, $voidTransferred); // before any money moves
    if ($o['payment_method'] === 'stripe' && (int)$o['total'] > 0) stripe_refund($o); // throws on failure, before we change anything
    if ($o['payment_method'] === 'paypal' && (int)$o['total'] > 0) paypal_refund($o); // the same
    if ($o['payment_method'] === 'razorpay' && (int)$o['total'] > 0) razorpay_refund($o); // the same
    $moved = tx(function () use ($orderId, $reason) {
        $upd = q("UPDATE {orders} SET status = 'refunded', decision_note = ?, closed_at = ? WHERE id = ? AND status = 'paid'", [mb_substr($reason, 0, 500) ?: null, now(), $orderId]);
        if ($upd->rowCount() !== 1) fail('Booking changed while refunding. Reload and check.');
        $moved = order_transferred_tickets($orderId); // the money has gone back: a ticket transferred since the check is voided too, and its holder told
        q("UPDATE {tickets} SET status = 'void' WHERE order_id = ?", [$orderId]);
        return $moved;
    });
    audit('order.refund', 'order', $orderId, ['reason' => $reason] + ($moved ? ['transferred_voided' => count($moved)] : []));
    contact_refresh((string)qv('SELECT buyer_email FROM {orders} WHERE id = ?', [$orderId]));
    email_order($orderId, 'refunded');
    email_transferred_void($orderId, $moved);
}

/** Moves stale holds to expired. Safe to run often. */
function expire_orders(): int
{
    $ids = q("SELECT id, status FROM {orders} WHERE status IN ('awaiting_approval','pending_payment') AND expires_at <= ? LIMIT 500", [now()])->fetchAll();
    $n = 0;
    foreach ($ids as $r) {
        $upd = q("UPDATE {orders} SET status = 'expired', closed_at = ? WHERE id = ? AND status = ? AND expires_at <= ?", [now(), $r['id'], $r['status'], now()]);
        if ($upd->rowCount() === 1) {
            $n++;
            if ($r['status'] === 'pending_payment' && qv('SELECT payment_method FROM {orders} WHERE id = ?', [$r['id']]) !== 'free') email_order((int)$r['id'], 'expired');
            elseif ($r['status'] === 'awaiting_approval') email_order((int)$r['id'], 'expired');
        }
    }
    return $n;
}

function answers_list(?string $json): array
{
    $a = $json ? json_decode($json, true) : [];
    return is_array($a) ? $a : [];
}
