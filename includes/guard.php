<?php
declare(strict_types=1);

namespace Gatecraft;

use WP_User, WP_Error, Throwable;

if (!defined('ABSPATH')) exit;

/*
 * Self-defence for the ticketing admin (the WordPress version of the Business Edition's guard):
 *  - Confirm it's you: the most damaging ticketing actions ask for the password (and the authenticator code when the
 *    person has one) again, so a stolen signed-in browser cannot hand out access, change payment details or copy
 *    everyone's details.
 *  - Security alerts to every Gatecraft admin, sent at once, for changes an attacker would make.
 *  - A new-browser notice to staff when their account signs in somewhere new.
 *  - Passwords found in known data breaches are refused, when the admin switches the check on (it contacts an outside
 *    service, so it is off until then). Only the first 5 characters of a hash of the password leave the site.
 */

const GUARD_CONFIRM_SECONDS = 900;
const GUARD_PENDING_SECONDS = 900;    // how long a held action waits on the confirm page
const GUARD_FAILED_SIGNINS = 25;      // failed staff sign-ins in an hour (whole site) before admins are told
const GUARD_DEVICE_COOKIE = 'gatecraft_dev';
const PWNED_RANGE_URL = 'https://api.pwnedpasswords.com/range/';

/** Why the person is asked again, shown on the confirm page. */
const GUARD_REASONS = [
    'access' => 'This changes who can sign in to the ticketing admin or what they can do.',
    'twofa' => 'This removes the authenticator app from an account.',
    'security' => 'This changes how people sign in to this site.',
    'payments' => 'This changes where buyers send their money.',
    'export' => 'This downloads the details of many people at once.',
    'pro' => 'This changes the Gatecraft Pro license or settings of this site.',
];

add_filter('gatecraft_admin_routes', fn(array $r) => array_merge($r, [
    ['GET', '/admin/confirm', 'a_guard_confirm_page', 'checkin'],
    ['POST', '/admin/confirm', 'a_guard_confirm', 'checkin'],
]));

/* ------------------------------------------------------------------ Confirm it's you */

function guard_recently_confirmed(): bool
{
    return time() - (int)sess_get('reauth_at', 0) < GUARD_CONFIRM_SECONDS;
}

/**
 * Call at the start of a dangerous action. Returns at once when the person confirmed it is them in the last
 * 15 minutes. Otherwise the request is held (encrypted, in the ticketing session) and the person is sent to
 * "Confirm it's you"; once they confirm, the held request runs as if it had just been sent.
 */
function sensitive_confirm(string $why): void
{
    if (!empty($GLOBALS['gatecraft_reauth_replay']) || guard_recently_confirmed()) return;
    $isPost = server('REQUEST_METHOD') === 'POST';
    // The form as sent (still slashed, as WordPress keeps $_POST), without its one-time tokens. Read only to hold it
    // until the person confirms; csrf_verify() already checked this request, and the replay is checked again.
    $post = $isPost ? array_diff_key($_POST, ['_csrf' => 1, '_gcnonce' => 1, '_reauth' => 1]) : []; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- see above
    $get = array_diff_key(wp_unslash($_GET), ['page' => 1, 'r' => 1]); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- held for a download link that checks its own nonce
    $json = wp_json_encode(['post' => $post, 'get' => $get]);
    if ($json === false) fail('This form could not be held while you confirm it is you. Check the text for unusual characters and try again.');
    $k = bin2hex(random_bytes(12));
    $pending = array_filter((array)sess_get('reauth_pending', []), fn($p) => is_array($p) && time() - (int)($p['at'] ?? 0) < GUARD_PENDING_SECONDS);
    $pending = array_slice($pending, -2, null, true) + [$k => [
        'why' => isset(GUARD_REASONS[$why]) ? $why : 'access',
        'route' => gatecraft_admin_route(),
        'method' => $isPost ? 'POST' : 'GET',
        'data' => base64_encode(encrypt_secret($json)),
        'files' => $isPost && array_filter($_FILES, fn($f) => is_array($f) && (int)($f['error'] ?? 4) !== 4), // phpcs:ignore WordPress.Security.NonceVerification.Missing -- only whether files were sent; this POST passed csrf_verify() in dispatch()
        'back' => (string)server('HTTP_REFERER'),
        'at' => time(),
    ]];
    sess_set('reauth_pending', $pending);
    redirect('/admin/confirm?k=' . $k);
}

/** The held request for $k, or null when it is unknown or too old. */
function guard_pending(string $k): ?array
{
    $p = ((array)sess_get('reauth_pending', []))[$k] ?? null;
    return preg_match('/^[a-f0-9]{24}$/', $k) && is_array($p) && time() - (int)($p['at'] ?? 0) < GUARD_PENDING_SECONDS ? $p : null;
}

/** True when the ticketing session started with Google sign-in (the person may never have known their password). */
function guard_signed_in_with_google(): bool
{
    return str_starts_with((string)sess_get('login_via', ''), 'google');
}

/** Problem with the password and code just sent, or null when they prove it is this person. Counts toward a limit. */
function reauth_problem(): ?string
{
    $u = wp_get_current_user();
    if (!$u->exists()) return 'Sign in again.';
    if (!rate_limit('reauth', (string)$u->ID, 8, 900)) return 'Too many tries. Please wait 15 minutes and try again.';
    $code = (int)account_row($u->ID)['totp_enabled'] === 1;
    $google = guard_signed_in_with_google();
    if (!$google) {
        // A password is compared as typed: sanitizing would change it. The form was checked by csrf_verify() in dispatch().
        $pass = isset($_POST['_rp']) && is_string($_POST['_rp']) ? wp_unslash($_POST['_rp']) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- see above
        if ($pass === '' || !wp_check_password($pass, $u->user_pass, $u->ID)) { audit('reauth.failed', 'user', $u->ID); return 'Your password is incorrect.'; }
    }
    if ($code && !totp_verify_user($u->ID, (string)preg_replace('/\D+/', '', post('_rc')))) { audit('reauth.failed', 'user', $u->ID); return 'The authenticator code did not match.'; }
    if ($google && !$code && time() - (int)sess_get('login_at', 0) > 600) return 'For your security, sign out and sign in again, then do this within 10 minutes.';
    return null;
}

function a_guard_confirm_page(): void
{
    $k = get_str('k');
    $p = guard_pending($k);
    // This page is printed inside wp-admin (too late to redirect), so an unknown or old request gets a plain message.
    if (!$p) { render('admin/error', ['code' => 410, 'title' => 'This confirmation has expired', 'message' => 'Go back and do it again. You will be asked to confirm it is you.', 'back' => '/admin', 'backLabel' => 'Back to dashboard']); return; }
    $code = (int)account_row(get_current_user_id())['totp_enabled'] === 1;
    $google = guard_signed_in_with_google();
    $back = (string)$p['back'];
    nocache_headers();
    render('admin/confirm', ['title' => 'Confirm it\'s you', 'nav' => '', 'k' => $k, 'why' => GUARD_REASONS[$p['why']] ?? GUARD_REASONS['access'],
        'askPassword' => !$google, 'askCode' => $code, 'hasFiles' => !empty($p['files']),
        'back' => $back !== '' && wp_validate_redirect($back, '') !== '' ? $back : '/admin']);
}

/** Check the password (and code), then run the held request. */
function a_guard_confirm(): void
{
    $k = post('k');
    $p = guard_pending($k);
    if (!$p) { flash('error', 'That confirmation has expired. Please do it again.'); redirect('/admin'); }
    $error = reauth_problem();
    if ($error !== null) { flash('error', $error); redirect('/admin/confirm?k=' . $k); }
    $pending = (array)sess_get('reauth_pending', []);
    unset($pending[$k]);
    sess_set('reauth_pending', $pending);
    sess_set('reauth_at', time());
    audit('reauth.ok', 'user', get_current_user_id(), ['why' => $p['why']]);
    $data = json_decode((string)decrypt_secret((string)base64_decode((string)$p['data'], true)), true);
    if (!is_array($data)) { flash('error', 'That confirmation has expired. Please do it again.'); redirect('/admin'); }
    if ($p['method'] === 'GET') {
        $q = (array)($data['get'] ?? []);
        redirect($p['route'] . ($q ? '?' . http_build_query($q) : ''));
    }
    // Run the held form with this request's fresh tokens; dispatch() checks them and the route's permission again.
    $_POST = (array)($data['post'] ?? []) + array_intersect_key($_POST, ['_csrf' => 1, '_gcnonce' => 1]); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified again by dispatch()
    $_REQUEST = $_POST + $_GET; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- same as above
    if ($p['back'] !== '') $_SERVER['HTTP_REFERER'] = $p['back']; // a refused change goes back to the page it came from
    $GLOBALS['gatecraft_reauth_replay'] = true;
    dispatch(all_admin_routes(), $p['route']);
    exit;
}

/* ------------------------------------------------------------------ Security alerts */

/** Every Gatecraft admin who can sign in (WordPress administrators and anyone given the gatecraft_admin capability). */
function guard_admin_ids(): array
{
    $ids = array_map('intval', get_users(['capability' => 'gatecraft_admin', 'fields' => 'ID', 'number' => 200]));
    if (!$ids) return [];
    $off = array_map('intval', q("SELECT user_id FROM {accounts} WHERE status = 'disabled' AND user_id IN (" . placeholders($ids) . ')', $ids)->fetchAll(Result::COLUMN));
    return array_values(array_diff($ids, $off));
}

/**
 * Tell every Gatecraft admin at once, in the admin and by email (sent now, not queued), so a takeover is noticed while
 * it is happening. Also written to the audit log. Never sent to the outside alert list.
 */
function security_alert(string $title, string $body, string $link = '/admin/audit'): void
{
    // Alerts quote names people typed (event titles, emails): tags are removed, so no markup reaches any mail client.
    $title = mb_substr(wp_strip_all_tags($title), 0, 190);
    $body = mb_substr(wp_strip_all_tags($body), 0, 1000);
    $who = wp_get_current_user();
    $by = $who->exists() ? ' by ' . ($who->display_name ?: $who->user_email) : '';
    $site = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
    $text = $body . "\n\nWhen: " . ldate('D j M Y, H:i T') . $by . "\nIP address: " . client_ip() . "\nSite: " . home_url('/')
        . "\n\nIf you did not expect this, sign in, check Staff and roles, the WordPress Users screen and the audit log, and change your password.\n" . url($link);
    foreach (guard_admin_ids() as $id) {
        $u = get_userdata($id);
        if (!$u) continue;
        q('INSERT INTO {notifications} (user_id, title, body, link, created_at) VALUES (?,?,?,?,?)', [$id, $title, mb_substr($body, 0, 500), safe_next($link, '/admin'), now()]);
        try {
            if (!wp_mail($u->user_email, '[' . $site . '] Security alert: ' . $title, $text)) log_debug('security alert: the email to admin ' . $id . ' was not sent');
        } catch (Throwable $t) { log_debug('security alert: ' . $t->getMessage()); }
    }
    audit('security.alert', null, null, ['title' => $title]);
}

/** Settings an attacker would change, with a plain line for each one that is about to change. */
function settings_watch_changes(array $out): array
{
    $labels = ['staff_2fa' => 'Two-step sign-in for staff', 'admin_ip_allowlist' => 'Admin allowed addresses', 'password_breach_check' => 'Breached password check',
        'login_max_attempts' => 'Sign-in attempts before a pause', 'login_lock_minutes' => 'Sign-in pause', 'staff_session_hours' => 'Staff session length',
        'session_idle_minutes' => 'Idle sign-out', 'free_email_confirm' => 'Email confirmation for free tickets', 'mail_from_address' => 'Email sender address', 'reply_to' => 'Reply-to address',
        // Which ways of paying take money: switching one on (after a new payment service is set up) alerts every admin.
        'pay_card' => 'Card payments (Stripe)', 'pay_paypal' => 'PayPal', 'pay_razorpay' => 'Razorpay', 'pay_konbini' => 'Konbini', 'pay_paypay_stripe' => 'PayPay through Stripe',
        'pay_local_eu' => 'European bank methods', 'pay_sepa' => 'SEPA Direct Debit', 'pay_ach' => 'ACH bank debit', 'pay_cashapp' => 'Cash App Pay', 'pay_amazon' => 'Amazon Pay',
        'pay_later_us' => 'Pay later (Affirm, Klarna, Afterpay)', 'pay_bank' => 'Bank transfer'];
    $lines = [];
    foreach ($out as $k => $v) {
        $before = setting($k);
        if ((string)$v === $before) continue;
        if (isset($labels[$k])) {
            $show = fn($x) => $x === '1' ? 'on' : ($x === '0' ? 'off' : ($x === '' ? '(empty)' : mb_substr(str_replace("\n", ', ', $x), 0, 200)));
            $lines[$labels[$k]] = $labels[$k] . ': ' . $show($before) . ' -> ' . $show((string)$v);
        }
        if ($k === 'offline_methods' && offline_payment_details_changed(json_decode($before, true), json_decode((string)$v, true))) {
            $lines['Payment details'] = 'Payment details (bank transfer, PayPay or other methods) were changed. Check them before more people pay.';
        }
    }
    return $lines;
}

/** True when the payment instructions (bank account, PayPay ID and so on) of any offline method change. */
function offline_payment_details_changed(mixed $old, mixed $new): bool
{
    $map = function ($list): array {
        $out = [];
        foreach (is_array($list) ? $list : [] as $m) {
            if (is_array($m) && isset($m['id'])) $out[(string)$m['id']] = trim(str_replace("\r", '', (string)($m['instructions'] ?? '')));
        }
        return $out;
    };
    $before = is_array($old) ? $map($old) : $map(array_values(offline_methods_all()));
    $after = $map($new);
    foreach ($after as $id => $text) if ($text !== '' && ($before[$id] ?? null) !== $text) return true;
    return false;
}

/*
 * Roles an attacker would hand out, however they are given: on Staff and roles, on the WordPress Users screen, by
 * another plugin or by WP-CLI. Watched with WordPress's own role hooks so nothing is missed.
 */
const GUARD_WATCHED_ROLES = ['administrator' => 'WordPress administrator', 'gatecraft_manager' => 'Ticketing manager'];

function guard_role_alert(int $userId, string $role, bool $added): void
{
    if (!isset(GUARD_WATCHED_ROLES[$role])) return;
    // A bulk change (many users at once) sends the first 5 alerts, then one summary, so the request does not time out.
    $n = $GLOBALS['gatecraft_role_alerts'] = ($GLOBALS['gatecraft_role_alerts'] ?? 0) + 1;
    if ($n === 6) register_shutdown_function(function () {
        $more = (int)$GLOBALS['gatecraft_role_alerts'] - 5;
        try { security_alert('More access changes', plural($more, 'more change') . ' to administrator or manager access were made at the same time. Check the WordPress Users screen and the audit log.', '/admin/users'); }
        catch (Throwable $t) { log_debug('role alert: ' . $t->getMessage()); }
    });
    if ($n > 5) { audit('security.role_change', 'user', $userId, ['role' => $role, 'added' => $added]); return; }
    $u = get_userdata($userId);
    $who = $u ? $u->user_email : 'User ' . $userId;
    try {
        security_alert($added ? 'New ' . strtolower(GUARD_WATCHED_ROLES[$role]) : GUARD_WATCHED_ROLES[$role] . ' access removed',
            $who . ($added ? ' was given ' : ' no longer has ') . GUARD_WATCHED_ROLES[$role] . ' access.', '/admin/users');
    } catch (Throwable $t) { log_debug('role alert: ' . $t->getMessage()); }
}

add_action('set_user_role', function ($userId, $role, $oldRoles) {
    $oldRoles = (array)$oldRoles;
    if (!in_array($role, $oldRoles, true)) guard_role_alert((int)$userId, (string)$role, true);
    foreach ($oldRoles as $r) if ($r !== $role) guard_role_alert((int)$userId, (string)$r, false);
}, 10, 3);
add_action('add_user_role', fn($userId, $role) => guard_role_alert((int)$userId, (string)$role, true), 10, 2);
add_action('remove_user_role', fn($userId, $role) => guard_role_alert((int)$userId, (string)$role, false), 10, 2);

/** Count failed sign-ins to staff accounts across the whole site; tell the admins once when an hour has an unusual number. */
add_action('wp_login_failed', function ($username) {
    $u = get_user_by(is_email((string)$username) ? 'email' : 'login', (string)$username);
    if (!$u || !($u->has_cap('gatecraft_checkin') || $u->has_cap('manage_options'))) return;
    rate_limit('guard-failed-signins', 'site', PHP_INT_MAX, 3600);
    if (rate_limit_hits('guard-failed-signins', 'site', 3600) === GUARD_FAILED_SIGNINS) {
        security_alert('Many failed staff sign-ins', GUARD_FAILED_SIGNINS . ' sign-ins to staff accounts failed in the last hour. Someone may be guessing passwords. '
            . 'Sign-ins are already paused per account and address. Check the audit log, and consider limiting the admin to your own addresses under Settings > Sign-in and security.');
    }
}, 20);

/* ------------------------------------------------------------------ New browser notice */

/** After a staff sign-in: a browser the account has not used before gets an email to the account owner. */
function guard_device_seen(WP_User $user): void
{
    $raw = isset($_COOKIE[GUARD_DEVICE_COOKIE]) ? sanitize_key(wp_unslash($_COOKIE[GUARD_DEVICE_COOKIE])) : '';
    $token = preg_match('/^[a-f0-9]{48}$/', $raw) ? $raw : '';
    $list = get_user_meta($user->ID, 'gatecraft_devices', true);
    $list = is_array($list) ? $list : [];
    $first = !$list;
    if ($token === '') $token = bin2hex(random_bytes(24));
    $h = hash('sha256', $token);
    $known = isset($list[$h]);
    $list[$h] = time();
    arsort($list);
    update_user_meta($user->ID, 'gatecraft_devices', array_slice($list, 0, 20, true)); // the 20 most recent browsers
    if (!headers_sent()) setcookie(GUARD_DEVICE_COOKIE, $token, ['expires' => time() + 400 * DAY_IN_SECONDS, 'path' => '/', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax']);
    // The first browser recorded for an account (everyone's current browser after this update) is not news.
    if (!$known && !$first) {
        $ua = isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '';
        gatecraft_notify_security_change($user->ID, 'Your account was just signed in to from a browser it has not used before (' . guard_browser_name($ua) . ')');
    }
}

/** "Chrome on Mac" from a user agent, for notices. */
function guard_browser_name(string $ua): string
{
    $b = match (true) {
        str_contains($ua, 'Edg/') => 'Edge', str_contains($ua, 'OPR/') => 'Opera', str_contains($ua, 'Firefox/') => 'Firefox',
        str_contains($ua, 'Chrome/') => 'Chrome', str_contains($ua, 'Safari/') => 'Safari', default => 'a browser',
    };
    $os = match (true) {
        str_contains($ua, 'iPhone') || str_contains($ua, 'iPad') => 'iPhone or iPad', str_contains($ua, 'Android') => 'Android',
        str_contains($ua, 'Mac OS X') => 'Mac', str_contains($ua, 'Windows') => 'Windows', str_contains($ua, 'Linux') => 'Linux', default => 'an unknown system',
    };
    return "$b on $os";
}

// Runs after the 2FA step (priority 1), which stops a sign-in that still needs the code; this sees only finished sign-ins.
add_action('wp_login', function ($login, $user) {
    if (!$user instanceof WP_User || !($user->has_cap('gatecraft_checkin') || $user->has_cap('manage_options'))) return;
    try { guard_device_seen($user); } catch (Throwable $t) { log_debug('new browser check: ' . $t->getMessage()); }
}, 20, 2);

/* ------------------------------------------------------------------ Breached passwords */

/**
 * How many times a password appears in breach data; 0 when not found, when the check is off, or when the service
 * cannot be reached (nobody is ever locked out of changing a password). Only the first 5 characters of the password's
 * SHA-1 hash are sent (k-anonymity), to a fixed address.
 */
function password_breach_count(string $p): int
{
    if ($p === '' || !setting_on('password_breach_check')) return 0;
    $h = strtoupper(sha1($p));
    $res = wp_remote_get(PWNED_RANGE_URL . substr($h, 0, 5), ['timeout' => 4, 'redirection' => 0, 'headers' => ['Add-Padding' => 'true'], 'user-agent' => 'Gatecraft']);
    if (is_wp_error($res) || (int)wp_remote_retrieve_response_code($res) !== 200) return 0;
    foreach (preg_split('/\r?\n/', (string)wp_remote_retrieve_body($res)) ?: [] as $line) {
        [$suffix, $count] = array_pad(explode(':', trim($line), 2), 2, '0');
        if (hash_equals(substr($h, 5), strtoupper($suffix))) return (int)$count;
    }
    return 0;
}

const GUARD_BREACHED = 'This password has appeared in data breaches, so attackers try it first. Choose a different one.';

// Profile screen and Add New User. WordPress has checked its own nonce; $user->user_pass holds the new password, if any.
add_action('user_profile_update_errors', function ($errors, $update, $user) {
    if ($errors instanceof WP_Error && !empty($user->user_pass) && password_breach_count((string)$user->user_pass) > 0) $errors->add('gatecraft_breached', GUARD_BREACHED);
}, 10, 3);

// "Set a new password" after a reset link (also used by staff invites). WordPress checked the reset key before this.
add_action('validate_password_reset', function ($errors, $user) {
    $pass = isset($_POST['pass1']) && is_string($_POST['pass1']) ? wp_unslash($_POST['pass1']) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- WordPress's reset form, checked by its key; a password is compared as typed
    if ($errors instanceof WP_Error && $user instanceof WP_User && password_breach_count($pass) > 0) $errors->add('gatecraft_breached', GUARD_BREACHED);
}, 10, 2);
