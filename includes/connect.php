<?php
declare(strict_types=1);

namespace Gatecraft;

use RuntimeException, Throwable;

if (!defined('ABSPATH')) exit;

/*
 * Integrations set up in the admin (from the Business Edition B.2026.5.3.0): Stripe, PayPal, Razorpay and Cloudflare
 * Turnstile here, Google sign-in and Google Sheets from Gatecraft Pro (gatecraft_connect_services).
 *
 *  - Keys are checked with the service before they are saved, and stored encrypted with the app key (encrypt_secret()).
 *  - Gatecraft creates its own webhook at Stripe and PayPal. Razorpay cannot do that by API, so Gatecraft makes the
 *    webhook secret itself and shows it once, with the address and events to add in Razorpay.
 *  - Saving asks the admin to confirm it's them, and every admin gets a security alert.
 *  - The first setup takes effect at once. Any later change waits CONNECT_DELAY seconds, and any admin can cancel it,
 *    so a stolen admin session cannot quietly send buyers' money to another account. Removing a service is immediate,
 *    but setting it up again within CONNECT_REMOVED_WINDOW counts as a change. A first payment service (Stripe, PayPal,
 *    Razorpay) also waits when another one already takes payments, or one was removed within CONNECT_REMOVED_WINDOW.
 *  - Every change to '_conn_meta' happens in one transaction holding its row lock (connect_meta_tx()), and a waiting
 *    change carries a random id ('_connc_<svc>'), so an older copy of the list can never apply or bring back a change.
 *  - Keys are saved only when they can be encrypted with a key that cannot be guessed (GATECRAFT_APP_KEY or strong salts).
 *  - A service with its keys in wp-config.php keeps using wp-config.php, and
 *    define('GATECRAFT_INTEGRATIONS_IN_CONFIG_ONLY', true) turns setting up in the admin off for every service.
 *
 * Storage: rows in Gatecraft's own settings table, '_conn_<key>' (in use), '_connp_<key>' (waiting) and '_conn_meta'.
 * That table is never exported (the event file, the personal data export and the reports read other tables), unlike
 * wp_options, which wp-admin/options.php lists and many backup and migration plugins copy. settings_cache() skips the
 * rows too, so setting() can never return one.
 */

const CONNECT_DELAY = 86400;
const CONNECT_REMOVED_WINDOW = 7 * 86400;
const CONNECT_STRIPE_EVENTS = ['checkout.session.completed', 'checkout.session.async_payment_succeeded', 'checkout.session.async_payment_failed'];
const CONNECT_PAYPAL_EVENTS = ['CHECKOUT.ORDER.APPROVED', 'PAYMENT.CAPTURE.COMPLETED', 'PAYMENT.CAPTURE.DENIED', 'PAYMENT.CAPTURE.REFUNDED'];
const CONNECT_RAZORPAY_EVENTS = ['payment_link.paid', 'payment_link.expired', 'payment_link.cancelled', 'refund.processed', 'refund.failed'];

add_filter('gatecraft_admin_routes', fn(array $r) => array_merge($r, [
    ['GET', '/admin/connect/{svc}', 'a_connect', 'settings'],
    ['POST', '/admin/connect/{svc}', 'a_connect_save', 'settings'],
    ['POST', '/admin/connect/{svc}/cancel', 'a_connect_cancel', 'settings'],
    ['POST', '/admin/connect/{svc}/remove', 'a_connect_remove', 'settings'],
]));

/**
 * service => name, keys the admin enters, keys Gatecraft fills in itself, reason for "Confirm it's you", one line for
 * the Integrations list, and ready() (the service works now, wherever its keys come from). Add-ons add services with
 * check (array $in): [values, notes], status (): [ok, lines, warnings], template (steps and fields) and file (true when
 * the key is uploaded as a JSON file).
 */
function connect_services(): array
{
    static $memo = null;
    if ($memo !== null) return $memo;
    $s = (array)apply_filters('gatecraft_connect_services', [
        'stripe' => ['name' => 'Stripe', 'keys' => ['stripe_secret'], 'auto' => ['stripe_webhook_secret', 'stripe_webhook_id'], 'why' => 'payments',
            'about' => 'Cards, Apple Pay, Google Pay, and local methods in Japan, Europe and the US', 'ready' => fn() => cfg('stripe_secret') !== ''],
        'paypal' => ['name' => 'PayPal', 'keys' => ['paypal_client_id', 'paypal_secret', 'paypal_mode'], 'auto' => ['paypal_webhook_id'], 'why' => 'payments',
            'about' => 'Pay with a PayPal account or a card on PayPal\'s page', 'ready' => fn() => paypal_ready()],
        'razorpay' => ['name' => 'Razorpay', 'keys' => ['razorpay_key_id', 'razorpay_key_secret'], 'auto' => ['razorpay_webhook_secret'], 'why' => 'payments',
            'about' => 'UPI, cards, netbanking and wallets in India', 'ready' => fn() => cfg('razorpay_key_id') !== '' && cfg('razorpay_key_secret') !== ''],
        'turnstile' => ['name' => 'Cloudflare Turnstile', 'keys' => ['turnstile_site_key', 'turnstile_secret'], 'auto' => [], 'why' => 'security',
            'about' => 'Bot protection for high-demand sales', 'ready' => fn() => function_exists(__NAMESPACE__ . '\\bot_check_ready') && bot_check_ready()],
    ]);
    // Add-ons register at plugins_loaded; remember the list only once they all have.
    if (did_action('init')) $memo = $s;
    return $s;
}

/* ------------------------------------------------------------------ Where each key comes from */

/** key => service, for every key this module answers in cfg(). paypal_sandbox is read from the saved paypal_mode. */
function connect_key_map(): array
{
    $m = [];
    foreach (connect_services() as $svc => $d) foreach (array_merge($d['keys'], $d['auto']) as $k) $m[$k] = $svc;
    if (isset($m['paypal_mode'])) $m['paypal_sandbox'] = $m['paypal_mode'];
    return $m;
}

/** True when wp-config.php holds this service's keys (GATECRAFT_<KEY>); then wp-config.php is used for all of them. */
function connect_in_file(string $svc): bool
{
    foreach (connect_services()[$svc]['keys'] ?? [] as $k) {
        if ($k === 'paypal_mode') continue;
        $c = 'GATECRAFT_' . strtoupper($k);
        if (defined($c) && trim((string)constant($c)) !== '') return true;
    }
    return false;
}

/** wp-config.php can switch setting up in the admin off for every service. */
function connect_locked(): bool
{
    return defined('GATECRAFT_INTEGRATIONS_IN_CONFIG_ONLY') && GATECRAFT_INTEGRATIONS_IN_CONFIG_ONLY;
}

/** Raw rows: '_conn_<key>' (in use), '_connp_<key>' (waiting), '_connc_<svc>' (waiting change id) and '_conn_meta'. Key values are encrypted. */
function connect_rows(bool $reset = false): array
{
    static $rows = null;
    if ($reset) $rows = null;
    if ($rows === null) {
        try {
            $rows = [];
            foreach (q('SELECT k, v FROM {settings} WHERE SUBSTR(k, 1, 5) = ?', ['_conn'])->fetchAll() as $r) $rows[(string)$r['k']] = (string)$r['v'];
        } catch (Throwable $t) {
            $rows = null;
            return [];
        }
    }
    return $rows;
}

function connect_db(string $key, bool $pending = false): string
{
    $raw = connect_rows()[($pending ? '_connp_' : '_conn_') . $key] ?? '';
    if ($raw === '') return '';
    $bin = base64_decode($raw, true);
    return $bin === false ? '' : (string)decrypt_secret($bin);
}

/** Waiting changes and removals: ['pending' => [svc => [due, by, at]], 'removed' => [svc => time]]. */
function connect_meta(): array
{
    $m = json_decode(connect_rows()['_conn_meta'] ?? '', true);
    return (is_array($m) ? $m : []) + ['pending' => [], 'removed' => []];
}

/**
 * Read, change and write '_conn_meta' in one transaction that holds its row lock, reading every row fresh, so a save,
 * a cancel, a removal and applying a due change never overwrite each other with an older copy. $fn gets the meta and
 * returns [new meta, or null to leave it, result]; the result is returned.
 */
function connect_meta_tx(callable $fn): mixed
{
    try {
        return tx(function () use ($fn) {
            q("INSERT IGNORE INTO {settings} (k, v) VALUES ('_conn_meta', '{}')");
            $m = json_decode((string)qv("SELECT v FROM {settings} WHERE k = '_conn_meta' FOR UPDATE"), true);
            connect_rows(true);
            [$new, $ret] = $fn((is_array($m) ? $m : []) + ['pending' => [], 'removed' => []]);
            if ($new !== null) connect_write('_conn_meta', (string)wp_json_encode($new));
            return $ret;
        });
    } finally {
        connect_rows(true);
    }
}

function connect_write(string $k, ?string $v): void
{
    if ($v === null) q('DELETE FROM {settings} WHERE k = ?', [$k]);
    else q('INSERT INTO {settings} (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)', [$k, $v]);
}

function connect_seal(string $plain): string
{
    return base64_encode(encrypt_secret($plain));
}

/**
 * The value cfg() returns for a connection key, or null to let cfg() read wp-config.php (any other key, a service whose
 * keys are in wp-config.php, or setting up in the admin switched off). Values being checked on the setup page win.
 */
function connect_value(string $key): mixed
{
    $svc = connect_key_map()[$key] ?? null;
    if ($svc === null) return null;
    if (isset($GLOBALS['gatecraft_connect_try'][$svc])) {
        $v = (string)($GLOBALS['gatecraft_connect_try'][$svc][$key === 'paypal_sandbox' ? 'paypal_mode' : $key] ?? '');
        return $key === 'paypal_sandbox' ? $v === 'sandbox' : $v;
    }
    if (connect_locked() || connect_in_file($svc)) return null;
    static $applied = false;
    if (!$applied && did_action('init')) { $applied = true; connect_apply_due(); }
    $v = connect_db($key === 'paypal_sandbox' ? 'paypal_mode' : $key);
    if ($v === '') return null; // nothing saved: cfg() reads wp-config.php as before
    return $key === 'paypal_sandbox' ? $v === 'sandbox' : $v;
}

/** Where a service's keys come from now: 'file', 'admin' or 'none'. */
function connect_source(string $svc): string
{
    if (connect_in_file($svc)) return 'file';
    if (connect_locked()) return 'none';
    // Saved rows count even when they cannot be read any more (connect_unreadable()): setting up again is then a change.
    foreach (connect_services()[$svc]['keys'] as $k) if ($k !== 'paypal_mode' && (connect_rows()['_conn_' . $k] ?? '') !== '') return 'admin';
    return 'none';
}

/** Keys saved in the admin that this site cannot decrypt any more (the salts or GATECRAFT_APP_KEY changed). */
function connect_unreadable(string $svc): bool
{
    foreach (connect_services()[$svc]['keys'] as $k) if ($k !== 'paypal_mode' && (connect_rows()['_conn_' . $k] ?? '') !== '' && connect_db($k) === '') return true;
    return false;
}

/** Keys can be stored only with an encryption key that cannot be guessed: GATECRAFT_APP_KEY, or salts that are not weak. */
function connect_can_store(): bool
{
    return app_key_own() !== null || !salts_weak();
}

function connect_is_payment(string $svc): bool
{
    return (connect_services()[$svc]['why'] ?? '') === 'payments';
}

/**
 * True when saving keys for $svc now is a first setup that applies at once. Not when the service has keys (a change),
 * was removed within CONNECT_REMOVED_WINDOW, or, for a payment service, when another payment service is set up (here or
 * in wp-config.php) or any was removed within CONNECT_REMOVED_WINDOW: a stolen admin session must not add its own
 * account next to the one a site already takes money with.
 */
function connect_first(string $svc, array $meta): bool
{
    if (connect_source($svc) !== 'none') return false;
    $recent = fn(string $s) => time() - (int)($meta['removed'][$s] ?? 0) <= CONNECT_REMOVED_WINDOW;
    if ($recent($svc)) return false;
    if (!connect_is_payment($svc)) return true;
    foreach (array_keys(connect_services()) as $s) {
        if ($s !== $svc && connect_is_payment($s) && (connect_source($s) !== 'none' || $recent($s))) return false;
    }
    return true;
}

/**
 * Bookings still waiting for a payment that the provider confirms later: Stripe konbini and bank debits, open Razorpay
 * links. After the keys change to another account these are not confirmed by themselves.
 */
function connect_open_delayed(string $svc): int
{
    if ($svc === 'stripe') {
        $names = array_merge(['Konbini'], array_map(fn($d) => (string)$d[1], array_values(STRIPE_DEBITS)));
        return (int)qv("SELECT COUNT(*) FROM {orders} WHERE status = 'pending_payment' AND payment_method = 'stripe' AND pay_option IN (" . placeholders($names) . ')', $names);
    }
    if ($svc === 'razorpay') return (int)qv("SELECT COUNT(*) FROM {orders} WHERE status = 'pending_payment' AND payment_method = 'razorpay' AND razorpay_link_id IS NOT NULL");
    return 0;
}

function connect_all_keys(string $svc): array
{
    $d = connect_services()[$svc];
    return array_merge($d['keys'], $d['auto']);
}

/* ------------------------------------------------------------------ Saving, waiting, applying */

/** Store checked values. A first setup applies now; anything else waits CONNECT_DELAY. Returns the time it takes effect. */
function connect_store(string $svc, array $vals): int
{
    $name = connect_services()[$svc]['name'];
    $first = connect_meta_tx(function (array $meta) use ($svc, $vals) {
        if (isset($meta['pending'][$svc])) fail('A change is already waiting. Cancel it first, then save the new keys.');
        $first = connect_first($svc, $meta);
        foreach (connect_all_keys($svc) as $k) {
            $v = (string)($vals[$k] ?? '');
            connect_write(($first ? '_conn_' : '_connp_') . $k, $v === '' ? null : connect_seal($v));
        }
        if ($first) {
            connect_write('_connc_' . $svc, null);
        } else {
            $id = bin2hex(random_bytes(8));
            connect_write('_connc_' . $svc, $id);
            $meta['pending'][$svc] = ['due' => time() + CONNECT_DELAY, 'by' => get_current_user_id(), 'at' => time(), 'change' => $id];
        }
        return [$meta, $first];
    });
    $when = $first ? time() : time() + CONNECT_DELAY;
    if ($first) {
        audit('connect.set', null, null, ['service' => $svc]);
        security_alert($name . ' connected', $name . ' was set up in the admin, under Settings, Integrations.', '/admin/connect/' . $svc);
    } else {
        audit('connect.change_requested', null, null, ['service' => $svc, 'due' => gmdate('c', $when)]);
        security_alert('New ' . $name . ' keys are waiting', 'New ' . $name . ' keys were saved. They take effect on ' . fmt_dt(ldate('Y-m-d H:i:s', $when)) . '. Until then the current keys stay in use. '
            . 'If nobody on your team made this change, open the link and cancel it now, then change your admin passwords.', '/admin/connect/' . $svc);
    }
    return $when;
}

/** Apply every change whose waiting time is over. Runs once per request, from the first connection key read. */
function connect_apply_due(): void
{
    $meta = connect_meta();
    $due = array_filter($meta['pending'], fn($p) => (int)($p['due'] ?? 0) <= time());
    foreach (array_keys($due) as $svc) {
        if (!isset(connect_services()[$svc])) continue; // an add-on that is switched off: its change waits until it is back
        $old = ['secret' => connect_db('stripe_secret'), 'id' => connect_db('stripe_webhook_id')];
        try {
            $done = connect_meta_tx(function (array $m) use ($svc) {
                $p = $m['pending'][$svc] ?? null;
                if (!is_array($p) || (int)($p['due'] ?? PHP_INT_MAX) > time()) return [null, null];
                $id = connect_rows()['_connc_' . $svc] ?? '';
                unset($m['pending'][$svc]);
                connect_write('_connc_' . $svc, null);
                $match = $id !== '' && hash_equals($id, (string)($p['change'] ?? ''));
                foreach (connect_all_keys($svc) as $k) {
                    // Only the change these waiting rows were saved with is applied. Anything else (an older copy of
                    // the list) is dropped, and the keys in use stay as they are.
                    if ($match) {
                        $v = connect_rows()['_connp_' . $k] ?? '';
                        connect_write('_conn_' . $k, $v === '' ? null : $v);
                    }
                    connect_write('_connp_' . $k, null);
                }
                return [$m, $match];
            });
        } catch (Throwable $t) {
            log_debug('connect apply ' . $svc . ': ' . $t->getMessage());
            continue;
        }
        if ($done === false) { audit('connect.change_dropped', null, null, ['service' => $svc]); continue; }
        if (!$done) continue;
        $name = connect_services()[$svc]['name'];
        audit('connect.changed', null, null, ['service' => $svc]);
        security_alert($name . ' keys changed', 'The ' . $name . ' keys saved a day ago are now in use.', '/admin/connect/' . $svc);
        $open = connect_open_delayed($svc);
        if ($open > 0) {
            security_alert($name . ': ' . plural($open, 'booking') . ' waiting for a payment', 'When the keys changed, ' . plural($open, 'booking') . ' still waited for a payment through ' . $name
                . ' (konbini, a bank debit or a payment link). If the new keys are for another account, these payments are not confirmed by themselves: check them in the old account and confirm them on the booking page. '
                . 'Refunds of payments made before the change must be made in the old account\'s dashboard.', '/admin/orders');
        }
        // The old webhook would only fail from now on: remove it from the old account (best effort).
        if ($svc === 'stripe' && $old['id'] !== '' && $old['id'] !== connect_db('stripe_webhook_id')) {
            connect_stripe_call($old['secret'], 'DELETE', 'webhook_endpoints/' . rawurlencode($old['id']));
        }
    }
}

/** Throw away a waiting change. Any admin can do this without confirming, so a change nobody made is easy to stop. */
function connect_cancel(string $svc): bool
{
    $hook = connect_meta_tx(function (array $m) use ($svc) {
        if (!isset($m['pending'][$svc])) return [null, null];
        $hook = $svc === 'stripe' ? [connect_db('stripe_secret', true), connect_db('stripe_webhook_id', true), connect_db('stripe_webhook_id')] : [];
        foreach (connect_all_keys($svc) as $k) connect_write('_connp_' . $k, null);
        connect_write('_connc_' . $svc, null);
        unset($m['pending'][$svc]);
        return [$m, $hook];
    });
    if ($hook === null) return false;
    // The webhook the waiting keys made in Stripe is not needed (best effort, after the lock is released).
    if ($hook && $hook[1] !== '' && $hook[1] !== $hook[2]) connect_stripe_call($hook[0], 'DELETE', 'webhook_endpoints/' . rawurlencode($hook[1]));
    $name = connect_services()[$svc]['name'];
    audit('connect.change_cancelled', null, null, ['service' => $svc]);
    security_alert($name . ' key change cancelled', 'The waiting change to the ' . $name . ' keys was cancelled. The current keys stay in use.', '/admin/connect/' . $svc);
    return true;
}

/** Remove the keys saved in the admin. Takes effect at once; setting up again soon after counts as a change. */
function connect_remove(string $svc): void
{
    $hook = connect_meta_tx(function (array $m) use ($svc) {
        $hook = $svc === 'stripe' ? [connect_db('stripe_secret'), connect_db('stripe_webhook_id')] : [];
        foreach (connect_all_keys($svc) as $k) { connect_write('_conn_' . $k, null); connect_write('_connp_' . $k, null); }
        connect_write('_connc_' . $svc, null);
        unset($m['pending'][$svc]);
        $m['removed'][$svc] = time();
        return [$m, $hook];
    });
    // Gatecraft's webhook in Stripe (best effort, after the lock is released).
    if ($hook && $hook[1] !== '') connect_stripe_call($hook[0], 'DELETE', 'webhook_endpoints/' . rawurlencode($hook[1]));
    $name = connect_services()[$svc]['name'];
    audit('connect.removed', null, null, ['service' => $svc]);
    security_alert($name . ' disconnected', 'The ' . $name . ' keys saved in the admin were removed.', '/admin/connect/' . $svc);
}

/* ------------------------------------------------------------------ Talking to the services */

/** [http code, decoded body]; code 0 when the service could not be reached. Nothing is logged: requests carry keys. */
function connect_http(string $url, array $args): array
{
    $res = wp_remote_request($url, $args + ['timeout' => 20]);
    if (is_wp_error($res)) return [0, []];
    return [(int)wp_remote_retrieve_response_code($res), json_decode((string)wp_remote_retrieve_body($res), true) ?: []];
}

/** One Stripe call with the given key. */
function connect_stripe_call(string $key, string $method, string $path, array $fields = []): array
{
    if ($key === '') return [0, []];
    return connect_http('https://api.stripe.com/v1/' . ltrim($path, '/'), ['method' => $method,
        'headers' => ['Stripe-Version' => '2024-06-20', 'Authorization' => 'Basic ' . base64_encode($key . ':')], 'body' => $method === 'POST' ? $fields : null]);
}

/** One PayPal call with the given app (an access token first). $path '' only checks the app. */
function connect_paypal_call(array $v, string $method, string $path, ?array $body = null): array
{
    $base = ($v['paypal_mode'] ?? '') === 'sandbox' ? 'https://api-m.sandbox.paypal.com' : 'https://api-m.paypal.com';
    [$code, $d] = connect_http($base . '/v1/oauth2/token', ['method' => 'POST',
        'headers' => ['Authorization' => 'Basic ' . base64_encode(($v['paypal_client_id'] ?? '') . ':' . ($v['paypal_secret'] ?? '')), 'Accept' => 'application/json'],
        'body' => ['grant_type' => 'client_credentials']]);
    if ($code === 0) return [0, []];
    $tok = (string)($d['access_token'] ?? '');
    if ($code !== 200 || $tok === '') return [$code === 200 ? 401 : $code, ['name' => 'AUTHENTICATION_FAILURE']];
    if ($path === '') return [200, []];
    return connect_http($base . '/' . ltrim($path, '/'), ['method' => $method, 'timeout' => 25,
        'headers' => ['Authorization' => 'Bearer ' . $tok, 'Content-Type' => 'application/json', 'Accept' => 'application/json'],
        'body' => $body === null ? null : wp_json_encode($body, JSON_UNESCAPED_SLASHES)]);
}

function connect_razorpay_call(string $id, string $secret, string $path): array
{
    return connect_http('https://api.razorpay.com/v1/' . ltrim($path, '/'), ['method' => 'GET', 'headers' => ['Authorization' => 'Basic ' . base64_encode($id . ':' . $secret)]]);
}

/** Webhooks need an address the services can reach: https and a public name, or the test address in wp-config.php. */
function connect_public_site(): bool
{
    if (connect_webhook_base() !== '') return true;
    $b = (string)cfg('base_url');
    $host = strtolower((string)wp_parse_url($b, PHP_URL_HOST));
    if (!str_starts_with($b, 'https://') || $host === '') return false;
    if (filter_var($host, FILTER_VALIDATE_IP)) return (bool)filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
    if ($host === 'localhost' || !str_contains($host, '.')) return false;
    foreach (['.localhost', '.local', '.test', '.example', '.invalid', '.internal', '.lan', '.home.arpa'] as $tld) if (str_ends_with($host, $tld)) return false;
    return true;
}

/** GATECRAFT_CONNECT_WEBHOOK_BASE (https only): a public address in front of a test site, set in wp-config.php only. */
function connect_webhook_base(): string
{
    $o = defined('GATECRAFT_CONNECT_WEBHOOK_BASE') ? rtrim((string)GATECRAFT_CONNECT_WEBHOOK_BASE, '/') : '';
    return str_starts_with($o, 'https://') ? $o : '';
}

/** The webhook address for a service: this site's, or the same path on the test address. */
function connect_webhook_url(string $svc): string
{
    $u = url('/webhooks/' . $svc);
    $o = connect_webhook_base();
    return $o === '' ? $u : $o . (string)wp_parse_url($u, PHP_URL_PATH);
}

/** A secret only Gatecraft and Razorpay know: 32 random bytes, base64url. */
function connect_new_secret(): string
{
    return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
}

/**
 * Check what the admin entered with the service itself, and add the automatic values (webhooks). Returns [values,
 * notes]; a note is [text, value to copy or '']. Throws RuntimeException with a message for the admin.
 */
function connect_check(string $svc, array $in): array
{
    $def = connect_services()[$svc];
    if (isset($def['check']) && is_callable($def['check'])) return ($def['check'])($in);
    $notes = [];
    switch ($svc) {
        case 'stripe':
            $key = trim((string)($in['stripe_secret'] ?? ''));
            if (!preg_match('/^(sk|rk)_(test|live)_[A-Za-z0-9]{10,200}$/', $key)) throw new RuntimeException('That does not look like a Stripe secret key. It starts with sk_test_ or sk_live_.');
            [$code] = connect_stripe_call($key, 'GET', 'payment_method_configurations?limit=20');
            if ($code === 0) throw new RuntimeException('Stripe could not be reached from this server. Try again in a minute.');
            if ($code === 401) throw new RuntimeException('Stripe did not accept this key. Copy it again from Developers, API keys.');
            if ($code === 403) throw new RuntimeException('This restricted key cannot read payment method settings. Use the standard secret key, or allow Payment method configurations (read) and Webhook endpoints (write).');
            if ($code >= 300) throw new RuntimeException('Stripe refused the check. Try again, or use the standard secret key.');
            $vals = ['stripe_secret' => $key, 'stripe_webhook_secret' => '', 'stripe_webhook_id' => ''];
            if (!connect_public_site()) {
                $notes[] = ['No webhook was made, because this site is not on a public https address. Card payments are still confirmed when buyers come back from Stripe. Konbini and SEPA need the webhook.', ''];
                return [$vals, $notes];
            }
            $url = connect_webhook_url('stripe');
            [, $list] = connect_stripe_call($key, 'GET', 'webhook_endpoints?limit=100');
            $keep = connect_db('stripe_webhook_id');
            foreach ((array)($list['data'] ?? []) as $w) {
                if (($w['url'] ?? '') !== $url) continue;
                if (($w['metadata']['gatecraft'] ?? '') === '1') { if (($w['id'] ?? '') !== $keep) connect_stripe_call($key, 'DELETE', 'webhook_endpoints/' . rawurlencode((string)$w['id'])); }
                else $notes[] = ['Stripe has another webhook for this address that was made by hand. Delete it in Stripe (Developers, Webhooks); Gatecraft made its own.', ''];
            }
            $f = ['url' => $url, 'description' => 'Gatecraft ' . wp_parse_url(home_url('/'), PHP_URL_HOST), 'metadata' => ['gatecraft' => '1'], 'api_version' => '2024-06-20', 'enabled_events' => CONNECT_STRIPE_EVENTS];
            [$c, $w] = connect_stripe_call($key, 'POST', 'webhook_endpoints', $f);
            if ($c === 403) throw new RuntimeException('This restricted key cannot create webhooks. Allow Webhook endpoints (write), or use the standard secret key.');
            if ($c >= 300 || $c === 0 || empty($w['secret']) || empty($w['id'])) throw new RuntimeException('Stripe did not create the webhook. Try again in a minute.');
            $vals['stripe_webhook_secret'] = (string)$w['secret'];
            $vals['stripe_webhook_id'] = (string)$w['id'];
            return [$vals, $notes];

        case 'paypal':
            $v = ['paypal_client_id' => trim((string)($in['paypal_client_id'] ?? '')), 'paypal_secret' => trim((string)($in['paypal_secret'] ?? '')),
                'paypal_mode' => ($in['paypal_mode'] ?? '') === 'sandbox' ? 'sandbox' : 'live', 'paypal_webhook_id' => ''];
            if (!preg_match('/^[A-Za-z0-9_-]{20,128}$/', $v['paypal_client_id'])) throw new RuntimeException('That does not look like a PayPal client ID. Copy it from Apps and Credentials.');
            if (!preg_match('/^[A-Za-z0-9_-]{20,128}$/', $v['paypal_secret'])) throw new RuntimeException('That does not look like a PayPal secret. Click Show next to Secret in your app and copy it.');
            [$code] = connect_paypal_call($v, 'GET', '');
            if ($code === 0) throw new RuntimeException('PayPal could not be reached from this server. Try again in a minute.');
            if ($code !== 200) throw new RuntimeException($v['paypal_mode'] === 'live' ? 'PayPal did not accept this client ID and secret. Check that the toggle in PayPal says Live, or choose Sandbox here.' : 'PayPal did not accept this client ID and secret. Check that the toggle in PayPal says Sandbox, or choose Live here.');
            if (!connect_public_site()) {
                $notes[] = ['No webhook was made, because this site is not on a public https address. Payments are still confirmed when buyers come back from PayPal.', ''];
                return [$v, $notes];
            }
            $url = connect_webhook_url('paypal');
            [$c, $w] = connect_paypal_call($v, 'POST', 'v1/notifications/webhooks', ['url' => $url, 'event_types' => array_map(fn($n) => ['name' => $n], CONNECT_PAYPAL_EVENTS)]);
            if ($c >= 200 && $c < 300 && !empty($w['id'])) { $v['paypal_webhook_id'] = (string)$w['id']; return [$v, $notes]; }
            if (($w['name'] ?? '') === 'WEBHOOK_URL_ALREADY_EXISTS' || $c === 400) {
                [, $all] = connect_paypal_call($v, 'GET', 'v1/notifications/webhooks');
                foreach ((array)($all['webhooks'] ?? []) as $x) if (($x['url'] ?? '') === $url && !empty($x['id'])) {
                    if (array_diff(CONNECT_PAYPAL_EVENTS, array_column((array)($x['event_types'] ?? []), 'name'))) $notes[] = ['Your PayPal app already had a webhook for this address. Check in PayPal that it sends these events:', implode(', ', CONNECT_PAYPAL_EVENTS)];
                    $v['paypal_webhook_id'] = (string)$x['id'];
                    return [$v, $notes];
                }
            }
            if (($w['name'] ?? '') === 'WEBHOOK_NUMBER_LIMIT_EXCEEDED') throw new RuntimeException('This PayPal app has the most webhooks it can have. Delete one you do not use, or create a new app for Gatecraft.');
            throw new RuntimeException('PayPal did not create the webhook. Try again, or check the app in PayPal.');

        case 'razorpay':
            $v = ['razorpay_key_id' => trim((string)($in['razorpay_key_id'] ?? '')), 'razorpay_key_secret' => trim((string)($in['razorpay_key_secret'] ?? ''))];
            if (!preg_match('/^rzp_(test|live)_[A-Za-z0-9]{8,40}$/', $v['razorpay_key_id'])) throw new RuntimeException('That does not look like a Razorpay Key ID. It starts with rzp_test_ or rzp_live_.');
            if (!preg_match('/^[A-Za-z0-9]{16,64}$/', $v['razorpay_key_secret'])) throw new RuntimeException('That does not look like a Razorpay Key Secret. Copy it again from API Keys.');
            [$code] = connect_razorpay_call($v['razorpay_key_id'], $v['razorpay_key_secret'], 'payments?count=1');
            if ($code === 0) throw new RuntimeException('Razorpay could not be reached from this server. Try again in a minute.');
            if ($code === 401) throw new RuntimeException('Razorpay did not accept this Key ID and Key Secret. Copy both again from API Keys, in the same mode.');
            if ($code >= 300) throw new RuntimeException('Razorpay refused the check. Try again in a minute.');
            // Razorpay webhooks cannot be made by API for most accounts: Gatecraft makes the secret and shows it once.
            $v['razorpay_webhook_secret'] = connect_new_secret();
            $notes[] = ['In Razorpay, open Accounts and Settings, Webhooks, and click Add New Webhook. Use this address:', connect_webhook_url('razorpay')];
            $notes[] = ['Paste this as the Secret. It is shown only now:', $v['razorpay_webhook_secret']];
            $notes[] = ['Tick these events, then save the webhook in Razorpay:', implode(', ', CONNECT_RAZORPAY_EVENTS)];
            if (!connect_public_site()) $notes[] = ['This site is not on a public https address yet, so Razorpay cannot reach the webhook until it is.', ''];
            return [$v, $notes];

        case 'turnstile':
            $v = ['turnstile_site_key' => trim((string)($in['turnstile_site_key'] ?? '')), 'turnstile_secret' => trim((string)($in['turnstile_secret'] ?? ''))];
            if (!preg_match('/^[0-3]x[A-Za-z0-9_-]{8,64}$/', $v['turnstile_site_key'])) throw new RuntimeException('That does not look like a Turnstile site key. It starts with 0x.');
            if (!preg_match('/^[0-3]x[A-Za-z0-9_-]{8,128}$/', $v['turnstile_secret'])) throw new RuntimeException('That does not look like a Turnstile secret key. It starts with 0x.');
            [$code, $d] = connect_http(TURNSTILE_VERIFY, ['method' => 'POST', 'body' => ['secret' => $v['turnstile_secret'], 'response' => 'gatecraft-check']]);
            if ($code === 0) throw new RuntimeException('Cloudflare could not be reached from this server. Try again in a minute.');
            if (in_array('invalid-input-secret', (array)($d['error-codes'] ?? []), true)) throw new RuntimeException('Cloudflare did not accept this secret key. Copy it again from the Turnstile widget.');
            return [$v, $notes];
    }
    throw new RuntimeException('Unknown service.');
}

/** Live state of a service for its setup page: [ok, lines, warnings]. */
function connect_status(string $svc): array
{
    $def = connect_services()[$svc];
    if (isset($def['status']) && is_callable($def['status'])) return ($def['status'])();
    $lines = []; $warn = []; $ok = false;
    switch ($svc) {
        case 'stripe':
            $key = (string)cfg('stripe_secret');
            if ($key === '') return [false, [], []];
            $lines['Mode'] = str_contains($key, '_live_') ? 'Live payments' : 'Test mode (no real money)';
            [$code, $d] = connect_stripe_call($key, 'GET', 'payment_method_configurations?limit=20');
            if ($code === 0) return [false, $lines, ['Stripe could not be reached just now.']];
            if ($code === 401) return [false, $lines, ['Stripe no longer accepts this key. It may have been rolled or deleted. Set up Stripe again with the new key.']];
            $ok = $code < 300;
            $conf = null;
            foreach ((array)($d['data'] ?? []) as $c) if (empty($c['parent']) && (!empty($c['is_default']) || $conf === null)) $conf = $c;
            $on = [];
            foreach (stripe_known_methods() as $type => [$label, $setting]) {
                $avail = is_array($conf) && !empty($conf[$type]['available']);
                if ($avail) $on[] = $label;
                if (is_array($conf) && !$avail && setting_on($setting)) $warn[] = $label . ' is on in Gatecraft but not in your Stripe account. Switch it on in Stripe, under Settings, Payment methods, or buyers will not see it.';
            }
            $lines['Switched on in Stripe'] = $on ? implode(', ', $on) : 'None';
            $wid = (string)cfg('stripe_webhook_id');
            if ($wid !== '') {
                [$c2, $w] = connect_stripe_call($key, 'GET', 'webhook_endpoints/' . rawurlencode($wid));
                $lines['Webhook'] = $c2 > 0 && $c2 < 300 ? (($w['status'] ?? '') === 'enabled' ? 'Made by Gatecraft, working' : 'Made by Gatecraft, switched off in Stripe') : 'Missing in Stripe';
                if ($c2 > 0 && $c2 < 300 && ($w['status'] ?? '') !== 'enabled') $warn[] = 'Stripe has switched the webhook off, usually after many failed deliveries. Set up Stripe again to make a new one.';
                if ($c2 >= 300) $warn[] = 'The webhook is missing in Stripe. Set up Stripe again to make a new one.';
            } elseif ((string)cfg('stripe_webhook_secret') === '') {
                $lines['Webhook'] = 'None';
                $warn[] = 'There is no webhook, so konbini and SEPA payments are not confirmed by themselves.';
            } else {
                $lines['Webhook'] = 'Set in wp-config.php';
            }
            $last = qv("SELECT MAX(paid_at) FROM {orders} WHERE payment_method = 'stripe'");
            $lines['Last card payment'] = $last ? fmt_dt((string)$last) : 'None yet';
            break;

        case 'paypal':
            if (!paypal_ready()) return [false, [], []];
            $v = ['paypal_client_id' => (string)cfg('paypal_client_id'), 'paypal_secret' => (string)cfg('paypal_secret'), 'paypal_mode' => cfg('paypal_sandbox') ? 'sandbox' : 'live'];
            $lines['Mode'] = $v['paypal_mode'] === 'sandbox' ? 'Sandbox (no real money)' : 'Live payments';
            $lines['Client ID'] = connect_mask($v['paypal_client_id']);
            $wid = (string)cfg('paypal_webhook_id');
            [$code] = connect_paypal_call($v, 'GET', $wid !== '' ? 'v1/notifications/webhooks/' . rawurlencode($wid) : '');
            if ($code === 0) return [false, $lines, ['PayPal could not be reached just now.']];
            if ($code === 401) return [false, $lines, ['PayPal no longer accepts this client ID and secret. Set up PayPal again.']];
            $ok = true;
            if ($wid === '') { $lines['Webhook'] = 'None'; $warn[] = 'There is no webhook, so payments that PayPal completes later are not confirmed by themselves.'; }
            else $lines['Webhook'] = $code < 300 ? 'Working' : 'Missing in PayPal';
            if ($wid !== '' && $code >= 300) $warn[] = 'The webhook is missing in PayPal. Set up PayPal again to make a new one.';
            break;

        case 'razorpay':
            $id = (string)cfg('razorpay_key_id');
            if ($id === '' || (string)cfg('razorpay_key_secret') === '') return [false, [], []];
            $lines['Mode'] = str_starts_with($id, 'rzp_live_') ? 'Live payments' : 'Test mode (no real money)';
            $lines['Key ID'] = connect_mask($id);
            $lines['Webhook secret'] = (string)cfg('razorpay_webhook_secret') !== '' ? 'Set' : 'Not set';
            [$code] = connect_razorpay_call($id, (string)cfg('razorpay_key_secret'), 'payments?count=1');
            if ($code === 0) return [false, $lines, ['Razorpay could not be reached just now.']];
            if ($code === 401) return [false, $lines, ['Razorpay no longer accepts this Key ID and Key Secret. Set up Razorpay again.']];
            $ok = $code < 300;
            if ((string)cfg('razorpay_webhook_secret') === '') $warn[] = 'There is no webhook secret, so payments are not confirmed by themselves.';
            break;

        case 'turnstile':
            $ok = function_exists(__NAMESPACE__ . '\\bot_check_ready') && bot_check_ready();
            if ($ok) {
                $lines['Site key'] = connect_mask((string)cfg('turnstile_site_key'));
                $lines['Events using it'] = (string)(int)qv("SELECT COUNT(*) FROM {events} WHERE bot_check = 1 AND status = 'published'");
            }
            break;
    }
    return [$ok, $lines, $warn];
}

function connect_mask(string $v): string
{
    return $v === '' ? 'Not set' : (strlen($v) > 14 ? substr($v, 0, 8) . '…' . substr($v, -4) : 'Set');
}

/* ------------------------------------------------------------------ Admin pages */

function connect_svc_or_404(string $svc): array
{
    $def = connect_services()[$svc] ?? null;
    if (!$def) abort(404, 'We could not find that page.');
    if (!can('settings')) abort(403); // the routes already need 'settings' (administrators); checked again here
    return $def;
}

/** Notes from the last save, shown once. They can hold a secret to copy, so they are kept encrypted in the session. */
function connect_take_notes(string $svc): array
{
    $all = (array)sess_get('connect_notes', []);
    $raw = (string)($all[$svc] ?? '');
    unset($all[$svc]);
    sess_set('connect_notes', $all);
    if ($raw === '') return [];
    $notes = json_decode((string)decrypt_secret((string)base64_decode($raw, true)), true);
    return is_array($notes) ? $notes : [];
}

function a_connect(string $svc): void
{
    $def = connect_svc_or_404($svc);
    $source = connect_source($svc);
    nocache_headers();
    $meta = connect_meta();
    $status = $source !== 'none' ? connect_status($svc) : [false, [], []];
    if (connect_unreadable($svc)) { $status[0] = false; $status[2][] = 'The saved keys cannot be read; set the service up again.'; }
    render('admin/connect', ['title' => $def['name'], 'nav' => 'settings', 'svc' => $svc, 'def' => $def, 'source' => $source, 'locked' => connect_locked(),
        'pending' => $meta['pending'][$svc] ?? null, 'status' => $status, 'public' => connect_public_site(), 'notes' => connect_take_notes($svc),
        'waits' => !connect_first($svc, $meta), 'canStore' => connect_can_store(), 'openDelayed' => connect_open_delayed($svc)]);
}

function a_connect_save(string $svc): void
{
    $def = connect_svc_or_404($svc);
    $here = '/admin/connect/' . $svc;
    if (connect_locked() || connect_in_file($svc)) { flash('error', 'These keys are set in wp-config.php on the server. Change them there.'); redirect($here); }
    if (!connect_can_store()) { flash('error', 'Keys cannot be saved safely on this site yet, because its secret keys in wp-config.php are missing or still the sample ones. Add GATECRAFT_APP_KEY or set proper salts in wp-config.php, then try again.'); redirect($here); }
    if (isset(connect_meta()['pending'][$svc])) { flash('error', 'A change is already waiting. Cancel it first, then save the new keys.'); redirect($here); }
    sensitive_confirm($def['why']);
    $in = [];
    foreach ($def['keys'] as $k) $in[$k] = (string)post($k);
    if (!empty($def['file'])) {
        $in[$def['keys'][0]] = connect_uploaded_json('connect_file');
        // A file cannot be carried through "Confirm it's you": ask for it again, without counting a try.
        if ($in[$def['keys'][0]] === '' && !empty($GLOBALS['gatecraft_reauth_replay'])) { flash('info', 'Thank you. Now choose the key file again and save.'); redirect($here); }
    }
    if (!rate_limit('connect-check', (string)get_current_user_id(), 20, 3600)) { flash('error', 'Too many tries. Please wait an hour and try again.'); redirect($here); }
    try {
        [$vals, $notes] = connect_check($svc, $in);
    } catch (RuntimeException $e) {
        audit('connect.check_failed', null, null, ['service' => $svc]);
        flash('error', $e->getMessage());
        redirect($here);
    }
    $wasNew = connect_source($svc) === 'none';
    $when = connect_store($svc, $vals);
    if ($when > time() && $svc === 'razorpay') $notes[] = ['Add this webhook in Razorpay now. It starts working when the new keys take effect. Then delete the old webhook in Razorpay.', ''];
    $all = (array)sess_get('connect_notes', []);
    $all[$svc] = $notes ? base64_encode(encrypt_secret((string)wp_json_encode($notes))) : '';
    sess_set('connect_notes', $all);
    if ($when <= time()) flash('success', $def['name'] . ' is connected.');
    elseif ($wasNew) flash('success', 'Saved. ' . $def['name'] . ' takes effect on ' . fmt_dt(ldate('Y-m-d H:i:s', $when)) . '. This site already takes payments another way, or a payment service was disconnected in the last week, so a new one waits a day. Every admin has been told, and any admin can cancel it until then.');
    else flash('success', 'Saved. The new keys take effect on ' . fmt_dt(ldate('Y-m-d H:i:s', $when)) . '. Every admin has been told, and any admin can cancel the change until then.');
    redirect($here);
}

/** The uploaded JSON key file, or '' (small files only; it is read here and never stored as a file). */
function connect_uploaded_json(string $field): string
{
    // This POST passed csrf_verify() in dispatch(). Only the upload's error code, size and temporary path are read.
    $err = isset($_FILES[$field]['error']) ? absint($_FILES[$field]['error']) : 4; // phpcs:ignore WordPress.Security.NonceVerification.Missing
    $size = isset($_FILES[$field]['size']) ? absint($_FILES[$field]['size']) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
    $tmp = isset($_FILES[$field]['tmp_name']) && is_string($_FILES[$field]['tmp_name']) ? sanitize_text_field($_FILES[$field]['tmp_name']) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- $_FILES is not slashed by WordPress, and unslashing would break Windows paths
    if ($err !== 0 || $tmp === '' || !is_uploaded_file($tmp) || $size > 20000) return '';
    return (string)file_get_contents($tmp); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local uploaded file
}

function a_connect_cancel(string $svc): void
{
    connect_svc_or_404($svc);
    $done = connect_cancel($svc);
    flash($done ? 'success' : 'error', $done ? 'The change was cancelled. The current keys stay in use.' : 'There was no change waiting.');
    redirect('/admin/connect/' . $svc);
}

function a_connect_remove(string $svc): void
{
    $def = connect_svc_or_404($svc);
    if (connect_source($svc) !== 'admin') { flash('error', 'There are no keys saved in the admin for this service.'); redirect('/admin/connect/' . $svc); }
    sensitive_confirm($def['why']);
    connect_remove($svc);
    flash('success', $def['name'] . ' was disconnected.');
    redirect('/admin/connect/' . $svc);
}
