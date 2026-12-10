<?php
declare(strict_types=1);

namespace Gatecraft;

use WP_User, WP_Error, WP_Session_Tokens, WP_CLI, RuntimeException, Throwable, Exception, DateTime, DateTimeImmutable, DateTimeZone, ZipArchive;

if (!defined('ABSPATH')) exit;


/**
 * Configuration. Secrets come from constants in wp-config.php, or from keys set up under Settings, Integrations and
 * stored encrypted (connect.php). A service with its keys in wp-config.php always uses wp-config.php:
 *   GATECRAFT_GOOGLE_CLIENT_ID, GATECRAFT_GOOGLE_CLIENT_SECRET, GATECRAFT_STRIPE_SECRET, GATECRAFT_STRIPE_WEBHOOK_SECRET,
 *   GATECRAFT_APP_KEY (optional), GATECRAFT_TRUSTED_PROXIES (optional, comma separated), GATECRAFT_ADMIN_IPS (optional).
 */
function cfg(string $key, $default = null)
{
    // Keys set up in the admin (connect.php), for a service that has none in wp-config.php.
    $c = function_exists(__NAMESPACE__ . '\\connect_value') ? connect_value($key) : null;
    if ($c !== null) return $c;
    switch ($key) {
        case 'google_client_id': return defined('GATECRAFT_GOOGLE_CLIENT_ID') ? (string)GATECRAFT_GOOGLE_CLIENT_ID : '';
        case 'google_client_secret': return defined('GATECRAFT_GOOGLE_CLIENT_SECRET') ? (string)GATECRAFT_GOOGLE_CLIENT_SECRET : '';
        case 'stripe_secret': return defined('GATECRAFT_STRIPE_SECRET') ? (string)GATECRAFT_STRIPE_SECRET : '';
        case 'stripe_webhook_secret': return defined('GATECRAFT_STRIPE_WEBHOOK_SECRET') ? (string)GATECRAFT_STRIPE_WEBHOOK_SECRET : '';
        case 'paypal_client_id': return defined('GATECRAFT_PAYPAL_CLIENT_ID') ? (string)GATECRAFT_PAYPAL_CLIENT_ID : '';
        case 'paypal_secret': return defined('GATECRAFT_PAYPAL_SECRET') ? (string)GATECRAFT_PAYPAL_SECRET : '';
        case 'paypal_webhook_id': return defined('GATECRAFT_PAYPAL_WEBHOOK_ID') ? (string)GATECRAFT_PAYPAL_WEBHOOK_ID : '';
        case 'razorpay_key_id': return defined('GATECRAFT_RAZORPAY_KEY_ID') ? (string)GATECRAFT_RAZORPAY_KEY_ID : '';
        case 'razorpay_key_secret': return defined('GATECRAFT_RAZORPAY_KEY_SECRET') ? (string)GATECRAFT_RAZORPAY_KEY_SECRET : '';
        case 'razorpay_webhook_secret': return defined('GATECRAFT_RAZORPAY_WEBHOOK_SECRET') ? (string)GATECRAFT_RAZORPAY_WEBHOOK_SECRET : '';
        case 'paypal_sandbox': return defined('GATECRAFT_PAYPAL_SANDBOX') && GATECRAFT_PAYPAL_SANDBOX;
        case 'turnstile_site_key': return defined('GATECRAFT_TURNSTILE_SITE_KEY') ? (string)GATECRAFT_TURNSTILE_SITE_KEY : '';
        case 'turnstile_secret': return defined('GATECRAFT_TURNSTILE_SECRET') ? (string)GATECRAFT_TURNSTILE_SECRET : '';
        case 'trusted_proxies': return defined('GATECRAFT_TRUSTED_PROXIES') ? array_filter(array_map('trim', explode(',', (string)GATECRAFT_TRUSTED_PROXIES))) : [];
        case 'admin_ip_allowlist': return defined('GATECRAFT_ADMIN_IPS') ? array_filter(array_map('trim', explode(',', (string)GATECRAFT_ADMIN_IPS))) : [];
        case 'currency': return setting('currency') ?: 'JPY';
        case 'currency_decimals': return (int)setting('currency_decimals');
        case 'base_url': return home_url('/' . gatecraft_base());
        case 'mail_from': return setting('mail_from_address') ?: (string)get_option('admin_email');
        case 'timezone': return wp_timezone_string();
        case 'env': return (defined('WP_DEBUG') && WP_DEBUG) ? 'development' : 'production';
    }
    return $default;
}

function gatecraft_base(): string
{
    $b = trim((string)setting('base_slug'), '/');
    return preg_match('#^[a-z0-9-]{2,40}$#', $b) ? $b : 'events';
}

/**
 * Database access goes through WordPress ($wpdb), with a small layer on top:
 *  - "?" placeholders, filled by type (int, float, string, NULL) and run through $wpdb->prepare();
 *  - {name} table names, expanded to the prefixed table;
 *  - integer columns returned as PHP ints (like the rest of the code expects), NULL as null;
 *  - errors raised as DbError instead of being printed;
 *  - transactions with READ COMMITTED isolation and SELECT ... FOR UPDATE row locks, which is what
 *    prevents two buyers from taking the last seats at the same time.
 */
final class DbError extends RuntimeException {}

final class Result implements \IteratorAggregate
{
    public const ASSOC = 0;
    public const COLUMN = 1;
    public const KEY_PAIR = 2;

    public function __construct(private array $rows, private int $affected) {}

    public function fetchAll(int $mode = self::ASSOC): array
    {
        if ($mode === self::COLUMN) return array_map(fn($r) => reset($r), $this->rows);
        if ($mode === self::KEY_PAIR) {
            $out = [];
            foreach ($this->rows as $r) { $v = array_values($r); $out[$v[0]] = $v[1] ?? null; }
            return $out;
        }
        return $this->rows;
    }

    public function fetch(): array|false
    {
        return $this->rows[0] ?? false;
    }

    public function fetchColumn(): mixed
    {
        return $this->rows ? reset($this->rows[0]) : false;
    }

    public function rowCount(): int
    {
        return $this->affected;
    }

    public function getIterator(): \ArrayIterator
    {
        return new \ArrayIterator($this->rows);
    }
}

/** Table name with the WordPress prefix. {orders} in SQL becomes wp_gatecraft_orders. */
function tbl(string $name): string
{
    global $wpdb;
    if ($name === 'wpusers') return $wpdb->users;
    // Tables of WordPress and other plugins on this site, read by the importer: {ext_posts} is wp_posts, {ext_em_events} wp_em_events.
    if (str_starts_with($name, 'ext_')) return $wpdb->prefix . substr($name, 4);
    return $wpdb->prefix . 'gatecraft_' . $name;
}

function sqlx(string $sql): string
{
    return preg_replace_callback('/\{([a-z_]+)\}/', fn($m) => '`' . tbl($m[1]) . '`', $sql);
}

/** Fill "?" placeholders safely through $wpdb->prepare(). */
function db_bind(string $sql, array $args): string
{
    global $wpdb;
    $sql = sqlx($sql);
    if (!$args) return $sql;
    $sql = str_replace('%', '%%', $sql);
    $vals = [];
    $i = 0;
    $args = array_values($args);
    $sql = preg_replace_callback('/\?/', function () use (&$i, $args, &$vals) {
        if (!array_key_exists($i, $args)) throw new DbError('Not enough values for the query placeholders.');
        $v = $args[$i++];
        if ($v === null) return 'NULL';
        if (is_bool($v)) { $vals[] = (int)$v; return '%d'; }
        if (is_int($v)) { $vals[] = $v; return '%d'; }
        if (is_float($v)) { $vals[] = $v; return '%f'; }
        $vals[] = (string)$v;
        return '%s';
    }, $sql);
    if ($i !== count($args)) throw new DbError('Too many values for the query placeholders.');
    // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- the SQL is built from fixed strings; every value is a placeholder.
    return $vals ? $wpdb->prepare($sql, ...$vals) : str_replace('%%', '%', $sql);
}

/** "?,?,?" for an IN (...) list: one placeholder per value, so every value goes through $wpdb->prepare(). */
function placeholders(array $values): string
{
    return $values ? implode(',', array_fill(0, count($values), '?')) : 'NULL';
}

function q(string $sql, array $args = []): Result
{
    global $wpdb;
    $prepared = db_bind($sql, $args);
    $suppress = $wpdb->suppress_errors(true);
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- custom tables; prepared in db_bind().
    $res = $wpdb->query($prepared); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- built by db_bind() with $wpdb->prepare() placeholders
    $wpdb->suppress_errors($suppress);
    if ($res === false) {
        $errno = str_contains((string)$wpdb->last_error, 'Duplicate entry') ? 1062 : 0;
        throw new DbError(esc_html('Database error: ' . $wpdb->last_error), (int)$errno);
    }
    $rows = [];
    if (is_array($wpdb->last_result) && $wpdb->last_result) {
        $types = (array)$wpdb->get_col_info('type', -1);
        $names = (array)$wpdb->get_col_info('name', -1);
        $intCols = [];
        foreach ($names as $k => $n) if (in_array((int)($types[$k] ?? 0), [1, 2, 3, 8, 9, 13], true)) $intCols[$n] = true;
        foreach ($wpdb->last_result as $obj) {
            $r = (array)$obj;
            foreach ($intCols as $n => $_) if (isset($r[$n])) $r[$n] = (int)$r[$n];
            $rows[] = $r;
        }
    }
    return new Result($rows, is_int($res) ? $res : 0);
}

function q1(string $sql, array $args = []): ?array
{
    $r = q($sql, $args)->fetch();
    return $r ?: null;
}

function qv(string $sql, array $args = [])
{
    return q($sql, $args)->fetchColumn();
}

function db_insert_id(): int
{
    global $wpdb;
    return (int)$wpdb->insert_id;
}

/** True on the SQLite database used by WordPress Playground (the SQLite Database Integration). */
function db_is_sqlite(): bool
{
    global $wpdb;
    return (defined('DB_ENGINE') && DB_ENGINE === 'sqlite') || (class_exists('WP_SQLite_DB') && $wpdb instanceof \WP_SQLite_DB);
}

/** Run $fn in a transaction (nested calls join the outer one). */
function tx(callable $fn)
{
    static $depth = 0;
    if ($depth > 0) return $fn();
    // MySQL and MariaDB: READ COMMITTED with row locks. SQLite (WordPress Playground) locks the whole database during a
    // write transaction, so it needs no isolation level and does not accept this statement.
    if (!db_is_sqlite()) q('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
    q('START TRANSACTION');
    $depth++;
    try {
        $r = $fn();
        q('COMMIT');
        return $r;
    } catch (Throwable $t) {
        try { q('ROLLBACK'); } catch (Throwable $ignored) {}
        throw $t;
    } finally {
        $depth--;
    }
}

/** Dates in the site's time zone (Settings > General), without changing PHP's default (WordPress expects UTC). */
function ldate(string $format, ?int $ts = null): string
{
    return (new DateTimeImmutable('@' . ($ts ?? time())))->setTimezone(wp_timezone())->format($format);
}

function lstrtotime(string $s)
{
    try {
        return (new DateTimeImmutable($s, wp_timezone()))->getTimestamp();
    } catch (Exception $e) {
        return false;
    }
}

function now(): string
{
    return ldate('Y-m-d H:i:s');
}

function e($s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Map an internal path ("/e/slug", "/admin/orders/5", "/uploads/x.png") to a real URL. */
function map_url(string $u): string
{
    if ($u === '' || $u[0] !== '/' || str_starts_with($u, '//')) return $u;
    if ($u === '/admin' || str_starts_with($u, '/admin/') || str_starts_with($u, '/admin?')) return gatecraft_admin_url($u);
    if (str_starts_with($u, '/uploads/')) return gatecraft_uploads()['url'] . '/' . basename(wp_parse_url($u, PHP_URL_PATH));
    if (str_starts_with($u, '/assets/')) return GATECRAFT_URL . 'assets/' . substr($u, 8);
    $path = wp_parse_url($u, PHP_URL_PATH) ?? '/';
    $qs = wp_parse_url($u, PHP_URL_QUERY);
    $frag = wp_parse_url($u, PHP_URL_FRAGMENT);
    $out = home_url('/' . gatecraft_base() . ($path === '/' ? '/' : rtrim($path, '/') . '/'));
    return $out . ($qs ? '?' . $qs : '') . ($frag ? '#' . $frag : '');
}

/** "/admin/events/5/tickets?x=1" -> wp-admin/admin.php?page=gatecraft-events&r=/events/5/tickets&x=1 */
function gatecraft_admin_url(string $u): string
{
    $path = wp_parse_url($u, PHP_URL_PATH) ?: '/admin';
    $qs = wp_parse_url($u, PHP_URL_QUERY);
    $frag = wp_parse_url($u, PHP_URL_FRAGMENT);
    $rest = substr($path, 6) ?: '';
    $seg = explode('/', ltrim($rest, '/'))[0] ?? '';
    $page = gatecraft_admin_page_for($seg);
    // A screen from an add-on that is not active (for example an old notification about approvals):
    // open the closest free screen instead of a WordPress "not allowed" page.
    if (!isset(admin_pages()[$page])) {
        [$page, $rest, $qs] = $seg === 'approvals' ? ['gatecraft-orders', '', 'status=awaiting_approval'] : ['gatecraft', '', ''];
    }
    $args = 'page=' . $page . ($rest !== '' && $rest !== '/' ? '&r=' . rawurlencode($rest) : '');
    return admin_url('admin.php?' . $args . ($qs ? '&' . $qs : '')) . ($frag ? '#' . $frag : '');
}

function gatecraft_admin_page_for(string $seg): string
{
    $map = ['' => 'gatecraft', 'notifications' => 'gatecraft', 'events' => 'gatecraft-events', 'categories' => 'gatecraft-events', 'tiers' => 'gatecraft-events', 'questions' => 'gatecraft-events',
        'venues' => 'gatecraft-venues', 'discounts' => 'gatecraft-discounts', 'approvals' => 'gatecraft-approvals', 'orders' => 'gatecraft-orders', 'tickets' => 'gatecraft-orders',
        'reports' => 'gatecraft-reports', 'export' => 'gatecraft-reports', 'checkin' => 'gatecraft-checkin', 'users' => 'gatecraft-users', 'settings' => 'gatecraft-settings', 'connect' => 'gatecraft-settings',
        'emails' => 'gatecraft-emails', 'audit' => 'gatecraft-audit', 'wallet' => 'gatecraft-settings', 'import' => 'gatecraft-audience',
        'about' => 'gatecraft-about', 'release-notes' => 'gatecraft-release-notes', 'license' => 'gatecraft-license', 'security' => 'gatecraft-security'];
    return $map[$seg] ?? 'gatecraft';
}

function url(string $path = '/', array $query = []): string
{
    $u = map_url('/' . ltrim($path, '/'));
    return $query ? $u . (str_contains($u, '?') ? '&' : '?') . http_build_query($query) : $u;
}

function redirect(string $to, int $code = 303): never
{
    gatecraft_session_save();
    nocache_headers();
    // wp_safe_redirect() only: this site, or the payment hosts allowed in gatecraft_redirect_hosts() (anything else goes to the dashboard).
    wp_safe_redirect(map_url($to), $code);
    exit;
}

/** Only allow same-site relative paths (prevents open redirects). */
function safe_next(?string $next, string $fallback = '/'): string
{
    $next = (string)$next;
    $decoded = rawurldecode($next);
    if ($next === '' || $next[0] !== '/' || str_starts_with($next, '//') || str_contains($next, '\\')
        || str_starts_with($decoded, '//') || str_contains($decoded, '\\') || preg_match('/[\x00-\x1f]/', $decoded)) {
        return $fallback;
    }
    return $next;
}

function flash(string $type, string $msg): void
{
    sess_push('flash', [$type, $msg]);
}

function take_flashes(): array
{
    $f = sess_get('flash', []);
    sess_del('flash');
    return $f;
}

class UserError extends RuntimeException {}

/** Thrown by abort() while a Tickets admin page is rendering; caught in gatecraft_admin_page(). */
/** Stops a Tickets admin page that is already rendering. The error to show is in $GLOBALS['gatecraft_admin_error']. */
class AdminAbort extends RuntimeException
{
}

/** Stop with a message for the person. The message is HTML-escaped here; json_out() callers decode it again (see error_text()). */
function fail(string $msg): never
{
    throw new UserError(esc_html($msg));
}

/** A UserError message as plain text again, for JSON answers read by script (shown with textContent). */
function error_text(\Throwable $ex): string
{
    return wp_specialchars_decode($ex->getMessage(), ENT_QUOTES);
}

function abort(int $code, string $msg = ''): never
{
    if (is_admin() && !wp_doing_ajax() && headers_sent()) {
        // Inside a Tickets admin page that is already rendering: show the error in place, with a way back.
        $seg = explode('/', trim(substr(gatecraft_current_path(), 6), '/'))[0] ?? '';
        $labels = ['events' => 'events', 'venues' => 'venues', 'discounts' => 'discounts', 'orders' => 'orders', 'tickets' => 'orders', 'approvals' => 'approvals',
                   'reports' => 'reports', 'checkin' => 'check-in', 'users' => 'staff and roles', 'settings' => 'settings', 'emails' => 'email log', 'audit' => 'audit log'];
        $seg = isset($labels[$seg]) ? $seg : '';
        $titles = [403 => 'You do not have access to this', 404 => 'This page no longer exists'];
        $error = ['code' => $code, 'title' => $titles[$code] ?? 'Something went wrong', 'message' => $msg ?: 'Access denied.',
            'back' => '/admin' . ($seg === 'tickets' ? '/orders' : ($seg ? '/' . $seg : '')), 'backLabel' => 'Back to ' . ($labels[$seg] ?? 'dashboard')];
        // Inside our admin page callback: stop the handler and let gatecraft_admin_page() show the error, so WordPress
        // finishes the admin screen itself.
        if (!empty($GLOBALS['gatecraft_admin_rendering'])) {
            $GLOBALS['gatecraft_admin_error'] = $error;
            throw new AdminAbort();
        }
        wp_die(esc_html($error['message']), esc_html($error['title']), ['response' => (int)$code, 'back_link' => true]);
    }
    if (is_admin() && !wp_doing_ajax()) wp_die(esc_html($msg ?: 'Access denied.'), esc_html__('Error', 'gatecraft'), ['response' => (int)$code, 'back_link' => true]);
    status_header($code);
    $titles = [403 => 'Access denied', 404 => 'Page not found', 405 => 'Method not allowed', 429 => 'Too many requests'];
    render('public/error', ['title' => $titles[$code] ?? 'Error', 'message' => $msg ?: ($titles[$code] ?? 'Error'), 'code' => $code]);
    exit;
}

function json_out(array $data, int $code = 200): never
{
    header('Cache-Control: no-store');
    wp_send_json(i18n_json($data), $code);
    exit;
}

/** Writes to the PHP error log only when WP_DEBUG is on, so production sites stay quiet. */
function log_debug(string $msg): void
{
    if (defined('WP_DEBUG') && WP_DEBUG) error_log('Gatecraft: ' . $msg); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- debug mode only
}

/** A request header or server value, unslashed and sanitized as plain text. */
function server(string $k): string
{
    return isset($_SERVER[$k]) ? sanitize_text_field(wp_unslash((string)$_SERVER[$k])) : '';
}

/*
 * Form input.
 *
 * Every POST request first goes through dispatch(), which stops it unless the WordPress nonce, the session token and the
 * Origin header are valid, and then checks the route's capability with current_user_can() (csrf_verify() in security.php
 * and require_perm() in auth.php). On top of that, every form value is read through post_field() below, which verifies
 * the nonce again as its own first step and returns nothing if it fails. Only then is the field read, and it is sanitized
 * for its type as it is read. The only other places that read $_POST or $_FILES verify a nonce the same way first:
 * post_all() below, uploaded_file() in upload.php, csrf_verify() in security.php and the sign-in step in wp.php.
 */
/**
 * One submitted form field, sanitized for its type. Returns null when the nonce is not valid or the field was not sent.
 *   line      one line of text, sanitize_text_field()
 *   text      multi-line text, clean_text()
 *   rich      rich text from the editor, rich_clean() (wp_kses() with a fixed allow list)
 *   url       web address, esc_url_raw() with https and http only
 *   path      local address (path and query), esc_url_raw(), must start with one "/"
 *   password  exactly as typed (as in WordPress core): only compared or handed to OpenSSL, never stored as text or printed
 *   json      decoded JSON, every text leaf clean_text()
 *   query     a query string, every value sanitize_text_field()
 *   list      an array field (qty[3]=2), every leaf clean_text()
 *   flag      1 when the field is sent and not empty, else 0
 *   sent      true when the field is sent at all
 */
function post_field(string $k, string $type = 'line')
{
    // 1. Verify the nonce, on its own. If it is missing or not valid, nothing is read.
    if (!isset($_POST['_gcnonce'])) {
        return null;
    }
    if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_gcnonce'])), 'gatecraft')) {
        return null;
    }

    // 2. Only then read the field, sanitized for its type.
    if ($type === 'sent') return isset($_POST[$k]);
    if ($type === 'flag') return !empty($_POST[$k]) ? 1 : 0;
    if (!isset($_POST[$k])) return null;
    if ($type === 'list') {
        if (!is_array($_POST[$k])) return null;
        return map_deep(wp_unslash($_POST[$k]), __NAMESPACE__ . '\\clean_text'); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every leaf goes through clean_text()
    }
    if (!is_string($_POST[$k])) return null;
    switch ($type) {
        case 'line':
            return sanitize_text_field(wp_unslash($_POST[$k]));
        case 'text':
            return trim(clean_text(wp_unslash($_POST[$k]))); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- clean_text() is the sanitizer
        case 'rich':
            // 1. wp_kses() with the editor's allow list. script, style and template are kept for one step (no attributes), only
            //    so that 2. rich_clean() can remove them together with their contents instead of leaving their text behind.
            // 3. A final wp_kses() with the editor's allow list alone.
            $html = wp_kses(wp_unslash($_POST[$k]), rich_allowed_html() + ['script' => [], 'style' => [], 'template' => []]);
            return wp_kses(rich_clean(trim($html)), rich_allowed_html());
        case 'url':
            return trim(esc_url_raw(wp_unslash($_POST[$k]), ['https', 'http']));
        case 'path':
            $v = esc_url_raw(wp_unslash($_POST[$k]));
            return str_starts_with($v, '/') && !str_starts_with($v, '//') ? $v : '';
        case 'password':
            return (string)wp_unslash($_POST[$k]); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- a password is used as typed (as in WordPress core); never stored as text or printed
        case 'json':
            $v = json_decode((string)wp_unslash($_POST[$k]), true); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- decoded here, every text leaf is sanitized on the next line
            return is_array($v) ? map_deep($v, fn($x) => is_string($x) ? clean_text($x) : (is_scalar($x) || $x === null ? $x : null)) : null;
        case 'query':
            $raw = (string)wp_unslash($_POST[$k]); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked and split here, every value is sanitized below
            if (str_contains($raw, "\0") || str_contains(urldecode($raw), "\0")) return ''; // parse_str() fails hard on a NUL byte (raw or %00) in newer PHP; a real query string never has one
            parse_str($raw, $q); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- split here, every value is sanitized on the next line
            return http_build_query(map_deep($q, 'sanitize_text_field'));
    }
    return null;
}

/** One-line text field. */
function post(string $k, $default = '')
{
    return post_field($k, 'line') ?? $default;
}

function post_int(string $k, int $default = 0): int
{
    $v = post($k);
    return is_string($v) && preg_match('/^-?\d+$/', $v) ? (int)$v : $default;
}

function post_bool(string $k): int
{
    return (int)post_field($k, 'flag');
}

/** True when the field was sent at all (checkbox groups send a hidden "_sent" marker). */
function post_has(string $k): bool
{
    return (bool)post_field($k, 'sent');
}

/** A local address to go back to; checked again by safe_next() where used. */
function post_path(string $k): string
{
    return (string)(post_field($k, 'path') ?? '');
}

/** A web address (https and http only). */
function post_url(string $k): string
{
    return (string)(post_field($k, 'url') ?? '');
}

/** A password or certificate passphrase, exactly as typed. */
function post_password(string $k): string
{
    return (string)(post_field($k, 'password') ?? '');
}

/** A JSON document sent by the admin screens (for example a page layout). */
function post_json(string $k): ?array
{
    $v = post_field($k, 'json');
    return is_array($v) ? $v : null;
}

/** A query string sent in a form field (to return to a filtered list). */
function post_query(string $k): string
{
    return (string)(post_field($k, 'query') ?? '');
}

/** Where a failed form goes back to: set by the handler, or the form's own _back field. */
function set_back(string $path): void
{
    $GLOBALS['gatecraft_back'] = $path;
}

/**
 * A checkout message from an embedded event returns the buyer to the page that showed it (any page on this site),
 * not to our own event page. Only a same-site path is accepted, and wp_safe_redirect() keeps the host.
 */
function set_back_site(string $path): void
{
    $path = safe_next($path, '');
    if ($path !== '') $GLOBALS['gatecraft_back_site'] = $path;
}

function back_site_url(): string
{
    return isset($GLOBALS['gatecraft_back_site']) ? home_url((string)$GLOBALS['gatecraft_back_site']) : '';
}

function back_target(): string
{
    return isset($GLOBALS['gatecraft_back']) ? (string)$GLOBALS['gatecraft_back'] : post_path('_back');
}

/**
 * Cleans one submitted text value: valid UTF-8 only, no control characters except tab and newline,
 * Windows line endings normalised. HTML is kept as text and escaped on output. Unlike
 * sanitize_textarea_field() it keeps percent sequences, so payment links in instructions survive.
 */
function clean_text($v): string
{
    $v = wp_check_invalid_utf8(is_scalar($v) ? (string)$v : '', true);
    $v = str_replace("\r\n", "\n", $v);
    return (string)preg_replace('/[\x00-\x08\x0B-\x1F\x7F]/u', '', $v);
}

/** A submitted multi-line text field ('' when missing or not a string). */
function post_text(string $k): string
{
    return (string)(post_field($k, 'text') ?? '');
}

/** A submitted array field (qty[3]=2, om[0][name]=...). */
function post_list(string $k): array
{
    $v = post_field($k, 'list');
    return is_array($v) ? $v : [];
}

/** Every submitted field, sanitized with clean_text(), for refilling a form after an error. */
function post_all(): array
{
    // 1. Verify the nonce, on its own. If it is missing or not valid, nothing is read.
    if (!isset($_POST['_gcnonce'])) {
        return [];
    }
    if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_gcnonce'])), 'gatecraft')) {
        return [];
    }

    // 2. Then read every field, sanitized.
    $all = map_deep(wp_unslash($_POST), __NAMESPACE__ . '\\clean_text'); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every leaf goes through clean_text()
    return is_array($all) ? $all : [];
}

/** A query string value (filters, tabs, search), sanitized with sanitize_text_field(). Read-only: GET never changes data. */
function get_str(string $k, string $default = ''): string
{
    if (!isset($_GET[$k]) || !is_string($_GET[$k])) return $default; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display value
    return sanitize_text_field(wp_unslash($_GET[$k])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display value
}

function get_int(string $k, int $default = 0): int
{
    $v = get_str($k);
    return ctype_digit($v) ? (int)$v : $default;
}

/** A local address in the query string (for example ?next=/e/summer), sanitized with esc_url_raw(). */
function get_path(string $k): string
{
    if (!isset($_GET[$k]) || !is_string($_GET[$k])) return ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only
    $v = esc_url_raw(wp_unslash($_GET[$k])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only
    return str_starts_with($v, '/') && !str_starts_with($v, '//') ? $v : '';
}

/** The whole query string, every value sanitized with sanitize_text_field(). Read-only (filters, rebuilding links). */
function get_all(): array
{
    return map_deep(wp_unslash($_GET), 'sanitize_text_field'); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only
}

/** datetime-local input to SQL datetime, or null. */
/** A Y-m-d date from a filter field, or '' when it is missing, malformed or does not exist. */
function date_in(string $v): string
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m)) return '';
    return checkdate((int)$m[2], (int)$m[3], (int)$m[1]) && (int)$m[1] >= 2000 && (int)$m[1] <= 2099 ? $v : '';
}

/**
 * A date and time typed in a form, in time zone $tz (an event row, a zone name, or null for the site's), as the SQL
 * datetime that is stored: always in the site's time zone, so every comparison with now() keeps working.
 */
function dt_in(?string $v, $tz = null): ?string
{
    $v = trim((string)$v);
    if ($v === '') return null;
    if (!preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(:\d{2})?$/', $v)) return null;
    $z = event_tz($tz);
    $d = DateTime::createFromFormat('Y-m-d\TH:i', $v, $z) ?: DateTime::createFromFormat('Y-m-d H:i:s', $v, $z) ?: DateTime::createFromFormat('Y-m-d H:i', $v, $z);
    if (!$d) return null;
    // Reject dates and times that do not exist (31 February, or 02:30 on the night the clocks go forward) instead of rolling them over.
    if ($d->format('Y-m-d H:i') !== substr(str_replace('T', ' ', $v), 0, 16)) return null;
    return $d->setTimezone(wp_timezone())->format('Y-m-d H:i:s');
}

/** A stored date and time as the event's local time, in a date() format (for calendar arithmetic in the event's zone). */
function event_local(string $stored, $ev, string $format = 'Y-m-d H:i:s'): string
{
    return (new DateTimeImmutable('@' . (int)lstrtotime($stored)))->setTimezone(event_tz($ev))->format($format);
}

/** The time zone of an event: its own, or the site's. Takes an event row, a zone name, a DateTimeZone or null. */
function event_tz($ev = null): DateTimeZone
{
    if ($ev instanceof DateTimeZone) return $ev;
    $z = is_array($ev) ? (string)($ev['timezone'] ?? '') : (string)$ev;
    return $z !== '' && tz_valid($z) ? new DateTimeZone($z) : wp_timezone();
}

function tz_valid(string $z): bool
{
    static $ids = null;
    $ids ??= array_flip(DateTimeZone::listIdentifiers());
    return isset($ids[$z]);
}

/** The time zone dates are shown in while a page or email about one event is built; null shows the site's. */
function display_tz($ev = null, bool $set = false): ?DateTimeZone
{
    static $tz = null;
    if ($set) $tz = $ev === null ? null : event_tz($ev);
    return $tz;
}

/** The zone to show a date in: the one given, else the current event's, else the site's. A row without a timezone field gives none. */
function shown_tz($tz = null): DateTimeZone
{
    if (is_array($tz) && !array_key_exists('timezone', $tz)) $tz = null;
    return $tz !== null ? event_tz($tz) : (display_tz() ?? wp_timezone());
}

function tz_is_site(DateTimeZone $z): bool
{
    return $z->getName() === wp_timezone()->getName();
}

/** A short name for a time zone at a moment: "CET", "JST", or "GMT+5:30" where the zone has none. */
function tz_label(DateTimeZone $z, int $ts): string
{
    $d = (new DateTimeImmutable('@' . $ts))->setTimezone($z);
    if (preg_match('/^[A-Z]{2,5}$/', $d->format('T'))) return $d->format('T');
    $o = $d->getOffset();
    return 'GMT' . ($o < 0 ? '-' : '+') . intdiv(abs($o), 3600) . (abs($o) % 3600 ? ':' . sprintf('%02d', intdiv(abs($o) % 3600, 60)) : '');
}

/** Time zones for a select: "Site time zone" first, then every zone by region. */
function tz_options(string $siteLabel): array
{
    $o = ['' => $siteLabel];
    foreach (DateTimeZone::listIdentifiers() as $z) if ($z !== 'UTC') $o[$z] = str_replace('_', ' ', $z);
    return $o + ['UTC' => 'UTC'];
}

/**
 * A date in the visitor's language, for languages other than English and Japanese (which keep their own formats):
 * the order, month names and 12 or 24 hours of that language. '' without the PHP intl extension.
 */
function intl_date(int $ts, DateTimeZone $z, string $skeleton): string
{
    $lang = current_language();
    if (in_array($lang, ['en', 'ja'], true) || !class_exists('IntlDatePatternGenerator')) return '';
    static $f = [];
    $key = $lang . '|' . $z->getName() . '|' . $skeleton;
    if (!isset($f[$key])) {
        $loc = language_locale($lang);
        $pattern = (new \IntlDatePatternGenerator($loc))->getBestPattern($skeleton);
        $f[$key] = $pattern !== false ? new \IntlDateFormatter($loc, \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, $z, null, $pattern) : null;
    }
    return $f[$key] ? (string)$f[$key]->format($ts) : '';
}

/** A stored date and time for a datetime-local field, in time zone $tz (an event row, a zone name, or the site's). */
function dt_val(?string $v, $tz = null): string
{
    $ts = $v ? lstrtotime($v) : false;
    return $ts !== false ? (new DateTimeImmutable('@' . $ts))->setTimezone(event_tz($tz))->format('Y-m-d\TH:i') : '';
}

function date_pattern(): string
{
    if (current_language() === 'ja') return 'Y年n月j日(D)';
    return match (setting('date_format')) { 'ymd' => 'Y/m/d (D)', 'us' => 'D, M j, Y', default => 'D j M Y' };
}

function time_pattern(): string
{
    return setting('time_format') === '12' ? 'g:i a' : 'H:i';
}

/*
 * Dates people read. $tz picks the time zone: an event row or zone name, else the event of the page or email being
 * built (display_tz()), else the site's. A time shown in another zone than the site's carries its short name ("CET").
 */
function fmt_dt(?string $dt, $tz = null): string
{
    $ts = $dt ? lstrtotime($dt) : false;
    if ($ts === false) return '';
    $z = shown_tz($tz);
    $out = intl_date($ts, $z, 'EEEdMMMyjm') ?: ldate_h(date_pattern() . (current_language() === 'ja' ? ' ' : ', ') . time_pattern(), $ts, $z);
    return tz_is_site($z) ? $out : $out . ' ' . tz_label($z, $ts);
}

function fmt_date(?string $dt, $tz = null): string
{
    $ts = $dt ? lstrtotime($dt) : false;
    if ($ts === false) return '';
    $z = shown_tz($tz);
    return intl_date($ts, $z, 'EEEdMMMy') ?: ldate_h(date_pattern(), $ts, $z);
}

function fmt_time(?string $dt, $tz = null): string
{
    $ts = $dt ? lstrtotime($dt) : false;
    if ($ts === false) return '';
    $z = shown_tz($tz);
    $out = intl_date($ts, $z, 'jm') ?: ldate_h(time_pattern(), $ts, $z);
    return tz_is_site($z) ? $out : $out . ' ' . tz_label($z, $ts);
}

/** A short date and time for busy lists: "1 Nov 13:04" this year, "1 Nov 2025" before. Japanese: "11/1 13:04". */
function fmt_short(?string $dt, $tz = null): string
{
    $ts = $dt ? lstrtotime($dt) : false;
    if ($ts === false) return '';
    $z = shown_tz($tz);
    $d = (new DateTimeImmutable('@' . $ts))->setTimezone($z);
    $thisYear = $d->format('Y') === (new DateTimeImmutable('now', $z))->format('Y');
    if (($s = intl_date($ts, $z, $thisYear ? 'dMMMjm' : 'dMMMy')) !== '') return $s;
    $ja = function_exists(__NAMESPACE__ . '\\current_language') && current_language() === 'ja';
    return $d->format($thisYear ? ($ja ? 'n/j H:i' : 'j M H:i') : ($ja ? 'Y/n/j' : 'j M Y'));
}

/** The payment method of a booking as a small coloured label with an icon. */
function payment_chip(array $o): string
{
    $m = (string)($o['payment_method'] ?? '');
    [$tone, $ic] = match ($m) {
        'stripe' => in_array($o['pay_option'] ?? '', ['Konbini', ...array_column(STRIPE_DEBITS, 1)], true) ? ['amber', ($o['pay_option'] ?? '') === 'Konbini' ? 'building' : 'clock'] : ['blue', 'cart'],
        'offline' => ['amber', 'clock'], 'paypal', 'razorpay' => ['blue', 'cart'], 'free' => ['grey', 'ticket'], 'comp' => ['violet', 'star'],
        'cash', 'door_card' => ['teal', 'scan'], 'imported' => ['slate', 'download'], default => ['grey', 'info'],
    };
    $label = payment_label($o);
    if ($label === '') return '';
    return '<span class="pchip pc-' . $tone . '" title="' . e($label) . '">' . icon($ic) . '<span>' . e($label) . '</span></span>';
}

/**
 * Currencies an event can sell in: code => [symbol, decimals, name]. Same table as the Business Edition.
 * Decimals follow ISO 4217 as Stripe uses them (JPY and KRW have none).
 */
function currency_table(): array
{
    return [
        'JPY' => ['¥', 0, 'Japanese yen'], 'USD' => ['$', 2, 'US dollar'], 'EUR' => ['€', 2, 'Euro'], 'GBP' => ['£', 2, 'Pound sterling'],
        'AUD' => ['A$', 2, 'Australian dollar'], 'CAD' => ['C$', 2, 'Canadian dollar'], 'NZD' => ['NZ$', 2, 'New Zealand dollar'],
        'SGD' => ['S$', 2, 'Singapore dollar'], 'HKD' => ['HK$', 2, 'Hong Kong dollar'], 'TWD' => ['NT$', 2, 'New Taiwan dollar'],
        'KRW' => ['₩', 0, 'South Korean won'], 'CNY' => ['CN¥', 2, 'Chinese yuan'], 'INR' => ['₹', 2, 'Indian rupee'],
        'THB' => ['฿', 2, 'Thai baht'], 'MYR' => ['RM', 2, 'Malaysian ringgit'], 'IDR' => ['Rp', 2, 'Indonesian rupiah'],
        'PHP' => ['₱', 2, 'Philippine peso'], 'VND' => ['₫', 0, 'Vietnamese dong'], 'AED' => ['AED ', 2, 'UAE dirham'],
        'SAR' => ['SAR ', 2, 'Saudi riyal'], 'QAR' => ['QAR ', 2, 'Qatari riyal'], 'CHF' => ['CHF ', 2, 'Swiss franc'],
        'SEK' => ['SEK ', 2, 'Swedish krona'], 'NOK' => ['NOK ', 2, 'Norwegian krone'], 'DKK' => ['DKK ', 2, 'Danish krone'],
        'PLN' => ['PLN ', 2, 'Polish złoty'], 'CZK' => ['Kč ', 2, 'Czech koruna'], 'MXN' => ['MX$', 2, 'Mexican peso'],
        'BRL' => ['R$', 2, 'Brazilian real'], 'ZAR' => ['R ', 2, 'South African rand'],
    ];
}

/** The currencies a site can choose as its own (Settings, Regional). It is the currency of new events. */
const SITE_CURRENCIES = ['JPY', 'USD', 'EUR', 'GBP', 'AUD', 'CAD', 'SGD', 'INR', 'PLN', 'CHF', 'SEK', 'DKK'];

/** The site currency. */
function site_currency(): string
{
    $c = strtoupper((string)cfg('currency', 'JPY'));
    return isset(currency_table()[$c]) ? $c : 'JPY';
}

/** A valid currency code: the one given, else the page's currency (money_ctx), else the site currency. */
function currency_code(?string $cur = null): string
{
    $cur = strtoupper(trim((string)$cur));
    if ($cur !== '' && isset(currency_table()[$cur])) return $cur;
    return money_ctx() ?? site_currency();
}

/**
 * The currency used when an amount is shown or read without one: set while a page or an email is about one event or
 * one booking. Pass false to clear. Returns the current value.
 */
function money_ctx(string|false|null $set = null): ?string
{
    static $ctx = null;
    if ($set === false) $ctx = null;
    elseif ($set !== null) { $set = strtoupper($set); $ctx = isset(currency_table()[$set]) ? $set : null; }
    return $ctx;
}

/** The currency of an event row (the site currency for an event without one). */
function event_currency(?array $ev): string
{
    $c = strtoupper((string)($ev['currency'] ?? ''));
    return isset(currency_table()[$c]) ? $c : site_currency();
}

/** Select options for a currency field: code => "CODE, name". */
function currency_options(?array $codes = null): array
{
    $o = [];
    foreach (currency_table() as $k => $c) if ($codes === null || in_array($k, $codes, true)) $o[$k] = $k . ', ' . $c[2];
    return $o;
}

function money(int $minor, ?string $cur = null): string
{
    $cur = currency_code($cur);
    [$sym, $dec] = currency_table()[$cur];
    // Languages other than English and Japanese: the separators and symbol position of that language ("1.234,50 €").
    $lang = function_exists(__NAMESPACE__ . '\\current_language') ? current_language() : 'en';
    if (!in_array($lang, ['en', 'ja'], true) && class_exists('NumberFormatter')) {
        static $nf = [];
        $nf[$lang] ??= new \NumberFormatter(language_locale($lang), \NumberFormatter::CURRENCY);
        $nf[$lang]->setAttribute(\NumberFormatter::FRACTION_DIGITS, $dec);
        $s = $nf[$lang]->formatCurrency($minor / (10 ** $dec), $cur);
        if ($s !== false) return $s;
    }
    return $sym . number_format($minor / (10 ** $dec), $dec);
}

/** Decimals of a currency (ISO 4217, as Stripe uses them); the page's or the site's currency when none is given. */
function currency_decimals(?string $cur = null): int
{
    return (int)currency_table()[currency_code($cur)][1];
}

/**
 * An amount as people type it, in minor units, or null when it is not a clear amount.
 * Both 12.50 and 12,50 mean twelve and a half; 1,234.56, 1.234,56, 1 234,56 and 1'234.56 all work.
 * A separator followed by exactly three digits is a thousands separator, because no currency here has three decimals.
 * Refused: signs, letters other than a currency code or symbol, more decimals than the currency has, broken digit groups.
 * Same rules as the Business Edition (parse_amount in src/helpers.php).
 */
function parse_amount(string $input, ?string $cur = null): ?int
{
    $dec = currency_decimals($cur);
    // Full-width digits and marks from a Japanese keyboard ("３，０００") read as ordinary ones.
    if (function_exists('mb_convert_kana')) $input = mb_convert_kana($input, 'as', 'UTF-8');
    $v = trim((string)preg_replace('/[\s\x{00A0}\x{202F}\x{2009}\']+/u', '', $input));
    if (str_contains($v, '-') || str_contains($v, "\u{2212}")) return null; // no negative amounts
    $v = (string)preg_replace('/^(?:[A-Za-z]{3}|[^\d.,]{1,4})|(?:[A-Za-z]{3}|[^\d.,]{1,4})$/u', '', $v);
    if ($v === '' || !preg_match('/^[\d.,]+$/', $v) || !preg_match('/\d/', $v)) return null;
    $lastDot = strrpos($v, '.'); $lastComma = strrpos($v, ',');
    $int = $v; $frac = '';
    if ($lastDot !== false && $lastComma !== false) {
        // Both appear: the one that comes last is the decimal mark.
        $mark = $lastDot > $lastComma ? '.' : ','; $group = $mark === '.' ? ',' : '.';
        [$int, $frac] = [substr($v, 0, max($lastDot, $lastComma)), substr($v, max($lastDot, $lastComma) + 1)];
        if (str_contains($frac, $group) || str_contains($int, $mark)) return null;
        if (!preg_match('/^\d{1,3}(' . preg_quote($group, '/') . '\d{3})*$/', $int)) return null;
        $int = str_replace($group, '', $int);
    } elseif ($lastDot !== false || $lastComma !== false) {
        $sep = $lastDot !== false ? '.' : ',';
        $parts = explode($sep, $v);
        if (count($parts) > 2 || strlen(end($parts)) === 3) {
            // One or more thousands separators: 1,234 or 1.234.567, or the Indian grouping (1,23,456) with commas.
            $q = preg_quote($sep, '/');
            if (!preg_match('/^\d{1,3}(' . $q . '\d{3})+$/', $v) && !($sep === ',' && preg_match('/^\d{1,2}(,\d{2})+,\d{3}$/', $v))) return null;
            $int = str_replace($sep, '', $v);
        } else {
            [$int, $frac] = $parts;
            if ($int === '') $int = '0';
        }
    }
    if ($frac !== '' && (strlen($frac) > $dec || !ctype_digit($frac))) return null;
    if (!ctype_digit($int)) return null;
    $int = ltrim($int, '0') ?: '0';
    if (strlen($int) > 12) return null;
    $minor = (int)$int * (10 ** $dec) + ($dec > 0 ? (int)str_pad($frac, $dec, '0') : 0);
    return $minor > 2000000000 ? null : $minor; // the database column's limit
}

/**
 * Lenient, for amounts that come from files and other plugins (importers). A plain machine number such as "3000.0000"
 * (Events Manager) or "15.00" is rounded to the currency; other text is read like a typed amount; anything still unclear
 * is read the old way (digits and the last dot). Use money_in() for what staff type, so they are told instead.
 */
function to_minor(string $input, ?string $cur = null): int
{
    $dec = currency_decimals($cur);
    $v = trim($input);
    if (preg_match('/^\d{1,12}(\.\d+)?$/', $v)) return min(2000000000, (int)round((float)$v * (10 ** $dec)));
    $m = parse_amount($v, $cur);
    if ($m !== null) return $m;
    $clean = (string)preg_replace('/[^0-9.]/', '', $v);
    if ($clean === '' || substr_count($clean, '.') > 1) return 0;
    return min(2000000000, max(0, (int)round(((float)$clean) * (10 ** $dec))));
}

/** An amount typed by staff: empty is 0, an unclear amount is refused with a message that names the field. */
function money_in(string $raw, ?string $cur, string $label): int
{
    if (trim($raw) === '') return 0;
    $m = parse_amount($raw, $cur);
    if ($m === null) {
        $code = currency_code($cur);
        fail(currency_decimals($cur) === 0
            ? sprintf('%s: enter a whole amount in %s, such as 3000 or 3,000.', $label, $code)
            : sprintf('%s: enter an amount in %s, such as 12.50 or 12,50.', $label, $code));
    }
    return $m;
}

function from_minor(int $minor, ?string $cur = null): string
{
    $dec = currency_decimals($cur);
    return number_format($minor / (10 ** $dec), $dec, '.', '');
}

function slugify(string $s): string
{
    $s = strtolower(trim((string)preg_replace('/[^A-Za-z0-9]+/', '-', $s), '-'));
    return $s !== '' ? substr($s, 0, 100) : 'event-' . bin2hex(random_bytes(3));
}

/**
 * Unlisted events are reached only by their address, so the address must not be guessable from the title.
 * event_private_slug() ends it with 12 random hex characters (48 bits); event_slug_base() removes that part again,
 * so a copy of an unlisted event never carries the original's private part.
 */
function event_slug_base(string $slug): string
{
    return (string)preg_replace('/-[a-f0-9]{12}$/', '', $slug);
}

function event_private_slug(string $slug): string
{
    if (preg_match('/-[a-f0-9]{12}$/', $slug)) return $slug;
    return rtrim(substr($slug, 0, 100), '-') . '-' . bin2hex(random_bytes(6));
}

/** True for an unlisted event whose address has no private part (made before private addresses existed): it can be guessed from the title. */
function event_address_guessable(array $ev): bool
{
    return ($ev['visibility'] ?? 'public') === 'unlisted' && !preg_match('/-[a-f0-9]{12}$/', (string)$ev['slug']);
}

/**
 * Gives an unlisted event a new private address and returns it. The old address stops working at once, also when it
 * already had a private part (a link that was shared too widely). Tickets and bookings keep working: they use the event's id.
 */
function event_renew_private_slug(int $id): string
{
    return tx(function () use ($id) {
        $ev = q1('SELECT id, slug, visibility FROM {events} WHERE id = ? FOR UPDATE', [$id]);
        if (!$ev) abort(404);
        if ($ev['visibility'] !== 'unlisted') fail('Only unlisted events have a private address.');
        $base = rtrim(substr(event_slug_base((string)$ev['slug']), 0, 100), '-') ?: 'event';
        do { $slug = $base . '-' . bin2hex(random_bytes(6)); } while (qv('SELECT 1 FROM {events} WHERE slug = ?', [$slug]));
        q('UPDATE {events} SET slug = ?, updated_at = ? WHERE id = ?', [$slug, now(), $id]);
        return $slug;
    });
}

/** Crockford base32 (no I, L, O, U): readable, unambiguous codes. */
function random_code(int $len): string
{
    $alphabet = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';
    $out = '';
    for ($i = 0; $i < $len; $i++) $out .= $alphabet[random_int(0, 31)];
    return $out;
}

function format_code(string $code): string
{
    return trim(chunk_split($code, 4, ' '));
}

/** Status for an order, worded for how it is being paid. */
function order_status_label(array $o): string
{
    if ($o['status'] === 'pending_payment' && ($o['payment_method'] ?? '') === 'free') return 'Email to confirm';
    if ($o['status'] === 'pending_payment' && ($o['payment_method'] ?? '') === 'offline') return 'Payment to confirm';
    if ($o['status'] === 'pending_payment' && ($o['payment_method'] ?? '') === 'stripe' && ($o['pay_option'] ?? '') === 'Konbini') return 'Awaiting konbini payment';
    if ($o['status'] === 'pending_payment' && ($o['payment_method'] ?? '') === 'stripe' && ($o['pay_option'] ?? '') === 'SEPA Direct Debit') return 'Awaiting SEPA Direct Debit';
    if ($o['status'] === 'pending_payment' && ($o['payment_method'] ?? '') === 'stripe' && ($o['pay_option'] ?? '') === 'ACH bank debit') return 'Awaiting ACH bank debit';
    return status_label($o['status']);
}

function order_badge(array $o): string
{
    return badge($o['status'], order_status_label($o));
}

function payment_label(array $o): string
{
    return match ($o['payment_method'] ?? null) {
        'stripe' => ($o['pay_option'] ?? '') ?: 'Card', 'paypal' => 'PayPal', 'razorpay' => 'Razorpay', 'free' => 'Free', 'offline' => $o['pay_option'] ?: 'Bank transfer',
        'comp' => 'Guest list', 'cash' => 'Cash at the door', 'door_card' => 'Card at the door', 'imported' => ($o['pay_option'] ?? '') ? 'Imported from ' . $o['pay_option'] : 'Imported', default => '',
    };
}

/** The buyer's payment instructions for an offline order, with the amount and reference filled in. */
function order_pay_instructions(array $o): string
{
    $tpl = (string)($o['pay_instructions'] ?? '');
    if ($tpl === '' && ($o['payment_method'] ?? '') === 'offline') $tpl = setting('bank_instructions');
    return fill_vars($tpl, ['amount' => money((int)$o['total'], $o['currency'] ?? null), 'booking_reference' => $o['reference'], 'pay_deadline' => fmt_dt($o['expires_at'] ?? null)]);
}

function status_label(string $s): string
{
    return [
        'awaiting_approval' => 'Awaiting approval', 'pending_payment' => 'Awaiting payment', 'paid' => 'Confirmed',
        'rejected' => 'Declined', 'cancelled' => 'Cancelled', 'expired' => 'Expired', 'refunded' => 'Refunded',
        'draft' => 'Draft', 'published' => 'Published', 'archived' => 'Archived',
    ][$s] ?? ucfirst(str_replace('_', ' ', $s));
}

function status_tone(string $s): string
{
    return match ($s) {
        'paid', 'published', 'ok', 'active', 'valid' => 'green',
        'awaiting_approval', 'pending_payment', 'draft', 'duplicate' => 'amber',
        'rejected', 'cancelled', 'refunded', 'void', 'invalid', 'wrong_event', 'disabled' => 'red',
        default => 'grey',
    };
}

function plural(int $n, string $one, ?string $many = null): string
{
    return $n . ' ' . ($n === 1 ? $one : ($many ?? $one . 's'));
}


/**
 * After a failed save, keep what the user typed so the form can be refilled (by app.js) instead of
 * making them start again. Passwords, tokens and files are never kept.
 */
function gatecraft_remember_input(string $path): void
{
    $flat = [];
    foreach (post_all() as $k => $v) {
        if (!is_string($k) || preg_match('/^_|pass|secret|token|card|^(current|new|confirm|code|otp)$/i', $k)) continue;
        if (is_array($v)) {
            if (array_is_list($v)) $flat[$k . '[]'] = array_map(fn($x) => is_scalar($x) ? (string)$x : '', $v);
            else foreach ($v as $sk => $sv) if (is_scalar($sv)) $flat[$k . '[' . $sk . ']'] = (string)$sv;
        } elseif (is_scalar($v)) {
            $flat[$k] = mb_substr((string)$v, 0, 100000);
        }
    }
    $json = wp_json_encode(['action' => map_url($path), 'data' => $flat]);
    if ($json !== false && strlen($json) < 250000) sess_set('old_input', $json);
}

/** One-time attribute carrying the input kept by gatecraft_remember_input(). */
/** The form values to put back after an error, as JSON for data-old (read once), or '' when there are none. */
function old_input_json(): string
{
    $j = sess_get('old_input');
    sess_del('old_input');
    return is_string($j) ? $j : '';
}
