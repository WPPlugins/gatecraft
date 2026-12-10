<?php
declare(strict_types=1);

namespace Gatecraft;

use RuntimeException;

if (!defined('ABSPATH')) exit;

/*
 * Buyer accounts. A buyer is not a WordPress user: they prove their email address with a 6-digit code (or Google, in
 * Gatecraft Pro) and are remembered in the Gatecraft session. A buyer session never signs in to WordPress, so it can
 * never open the admin. Staff keep their WordPress accounts, passwords and authenticator codes (auth.php).
 *
 * The email and name are stored encrypted. Lookups use a keyed hash of the email.
 */

const CUSTOMER_CODE_SECONDS = 600;
const CUSTOMER_CODE_TRIES = 5;
const CUSTOMER_CODE_SITE_PER_HOUR = 200;
const CUSTOMER_CODE_EMAIL_PER_DAY = 10;

/* ---------- Encrypted fields ---------- */

/** "v1:" names the format, so a later one can be told apart. Key changes are covered by app_keys(). */
function field_encrypt(string $plain): string
{
    return 'v1:' . encrypt_secret($plain);
}

function field_decrypt(?string $blob): ?string
{
    return $blob !== null && str_starts_with($blob, 'v1:') ? decrypt_secret(substr($blob, 3)) : null;
}

/** A searchable stand-in for an encrypted value: the same value and key always give the same hash. */
function field_hash(string $value, string $key): string
{
    return hash_hmac('sha256', $value, hash_hmac('sha256', 'gatecraft-blind-index-v1', $key, true));
}

/* ---------- Accounts ---------- */

/** The address as accounts store and compare it, or null when it is not one. */
function customer_email_clean(string $email): ?string
{
    $email = strtolower(trim($email));
    return strlen($email) <= 190 && is_email($email) ? $email : null;
}

function customer_by_email(string $email): ?array
{
    foreach (app_keys(true) as $i => $key) {
        $row = q1('SELECT * FROM {customers} WHERE email_hash = ?', [field_hash($email, $key)]);
        if (!$row) continue;
        // Saved under the key in use before: move it to the current one.
        if ($i > 0) q('UPDATE {customers} SET email_enc = ?, email_hash = ? WHERE id = ?', [field_encrypt($email), field_hash($email, app_key()), $row['id']]);
        return $row;
    }
    return null;
}

/** The account for a verified address, made if there is none. */
function customer_ensure(string $email): array
{
    $row = customer_by_email($email);
    if ($row) return $row;
    q('INSERT IGNORE INTO {customers} (email_enc, email_hash, created_at) VALUES (?, ?, ?)', [field_encrypt($email), field_hash($email, app_key()), now()]);
    return customer_by_email($email) ?? fail('We could not sign you in. Please try again.');
}

/** The signed-in buyer account of this browser, or null. */
function current_customer(): ?array
{
    if (empty($GLOBALS['gatecraft_session_on'])) {
        // A shortcode or block on a WordPress page: read the session only when the browser has one.
        if (!isset($_COOKIE[gatecraft_session_cookie()])) return null;
        gatecraft_session_start();
    }
    $id = (int)sess_get('customer_id');
    if (!$id) return null;
    $row = q1('SELECT * FROM {customers} WHERE id = ?', [$id]);
    $email = $row ? field_decrypt($row['email_enc']) : null;
    if ($email === null || (int)$row['session_ver'] !== (int)sess_get('customer_ver')) {
        sess_del('customer_id', 'customer_ver');
        return null;
    }
    $name = field_decrypt($row['name_enc'])
        ?? (string)qv('SELECT buyer_name FROM {orders} WHERE customer_id = ? ORDER BY id DESC LIMIT 1', [$id]);
    // The shape of current_user(), so pages and checkout treat both alike. No WordPress user: id 0.
    return ['id' => 0, 'customer_id' => $id, 'email' => $email, 'name' => $name, 'role' => 'customer'];
}

/** Whoever is buying: the signed-in buyer account, else the signed-in WordPress user. */
function current_buyer(): ?array
{
    $c = current_customer();
    if ($c) return $c;
    $u = current_user();
    return $u ? $u + ['customer_id' => 0] : null;
}

/** Bookings made with this address (as a guest, or while signed in to WordPress) join the account. */
function customer_attach_orders(int $id, string $email): void
{
    // BINARY: the table's collation also matches accented look-alikes, which would hand over someone else's booking.
    q('UPDATE {orders} SET customer_id = ? WHERE customer_id IS NULL AND buyer_email = ? AND BINARY LOWER(buyer_email) = ?', [$id, $email, $email]);
    $wp = get_user_by('email', $email);
    if ($wp && strtolower($wp->user_email) === $email) q('UPDATE {orders} SET customer_id = ? WHERE customer_id IS NULL AND user_id = ?', [$id, (int)$wp->ID]);
}

/** Sign this browser in as a buyer whose address has just been verified. */
function customer_login(array $row, string $email, string $method): void
{
    gatecraft_session_regenerate();
    sess_del('csrf', 'signin', 'oauth');
    sess_set('customer_id', (int)$row['id']);
    sess_set('customer_ver', (int)$row['session_ver']);
    q('UPDATE {customers} SET last_login_at = ? WHERE id = ?', [now(), $row['id']]);
    customer_attach_orders((int)$row['id'], $email);
    audit('customer.login', 'customer', (int)$row['id'], ['method' => $method]);
}

/** End every sign-in of this account, on every device. */
function customer_sign_out_everywhere(int $id): void
{
    q('UPDATE {customers} SET session_ver = session_ver + 1 WHERE id = ?', [$id]);
}

/* ---------- The emailed code ---------- */

function customer_code_hash(string $email, string $code): string
{
    return hash_hmac('sha256', 'gc-signin|' . $email . '|' . $code, app_key());
}

/** The code waiting to be typed in this browser, or null. */
function customer_code_pending(): ?array
{
    $s = sess_get('signin');
    return is_array($s) && time() <= (int)$s['until'] ? $s : null;
}

/**
 * Email a 6-digit code. The code is kept (hashed) only in this browser's session, so it works only where it was asked
 * for. Any address can ask, and nothing is looked up, so the answer says nothing about who has an account.
 */
function customer_code_send(string $email, string $next): void
{
    rate_limit_or_abort('signin-ip', 10, 3600);
    rate_limit_or_abort('signin-email', 5, 3600, $email);
    // With 5 tries a code, this caps how often one address can be guessed at, however patient the guesser.
    rate_limit_or_abort('signin-email-day', CUSTOMER_CODE_EMAIL_PER_DAY, 86400, $email);
    if (!rate_limit('signin-site', 'all', CUSTOMER_CODE_SITE_PER_HOUR, 3600)) {
        if (!get_transient('gatecraft_signin_cap')) {
            set_transient('gatecraft_signin_cap', 1, HOUR_IN_SECONDS);
            security_alert('Sign-in codes paused for an hour', 'More sign-in codes were asked for in one hour than this site allows, so no more are sent for now. Someone may be using the sign-in form to send email.');
        }
        abort(429, 'Too many attempts. Please wait a few minutes and try again.');
    }
    $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    sess_set('signin', ['email' => $email, 'hash' => customer_code_hash($email, $code), 'nonce' => bin2hex(random_bytes(8)),
        'until' => time() + CUSTOMER_CODE_SECONDS, 'next' => $next]);

    $heading = t('Your sign-in code');
    $paras = [$code, t('Type this code in the browser where you asked for it. It works once, for 10 minutes.'), t('If you did not ask for it, you can ignore this email.')];
    $html = i18n_html(render_partial('email/layout', ['pay' => null, 'info' => null, 'heading' => $heading, 'paras' => $paras,
        'button' => null, 'order' => null, 'items' => [], 'tickets' => []]));
    try {
        // Sent at once and never queued, so the code is not stored.
        send_mail_now(['to_email' => $email, 'to_name' => '', 'subject' => $heading . ' - ' . setting('brand_name'), 'html' => $html,
            'text_body' => $heading . "\n\n" . implode("\n\n", $paras) . "\n", 'meta' => null]);
    } catch (RuntimeException $ex) {
        sess_del('signin');
        log_debug('sign-in code not sent: ' . $ex->getMessage());
        fail('We could not send the email. Please try again in a few minutes.');
    }
}

/** Check the typed code and sign in. Returns where to go next. */
function customer_code_verify(string $code): string
{
    rate_limit_or_abort('signin-try', 20, 900);
    $s = customer_code_pending();
    if (!$s) {
        sess_del('signin');
        fail('That code has expired. Ask for a new one.');
    }
    // Counted in the database, not in the session, so requests sent side by side cannot get extra guesses.
    if (!rate_limit('signin-code', $s['nonce'], CUSTOMER_CODE_TRIES, 86400)) {
        sess_del('signin');
        fail('Too many wrong codes. Ask for a new one.');
    }
    if (!hash_equals($s['hash'], customer_code_hash($s['email'], (string)preg_replace('/\D/', '', $code)))) {
        fail('That code did not match. Check the newest email and try again.');
    }
    customer_login(customer_ensure($s['email']), $s['email'], 'email code');
    return safe_next($s['next'], '/account');
}
