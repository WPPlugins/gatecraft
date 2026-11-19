<?php
declare(strict_types=1);

namespace Gatecraft;

use FilesystemIterator, Generator, RecursiveCallbackFilterIterator, RecursiveDirectoryIterator, RecursiveIteratorIterator, SplFileInfo, Throwable;

if (!defined('ABSPATH')) exit;

/*
 * Security check: every Gatecraft program file compared once an hour with a record of the release.
 *  - Gatecraft: the file list the release was built with (files.json, written by bin/build free). With "Compare with
 *    WordPress.org" switched on, the checksums WordPress.org publishes for the installed version are used instead, so a
 *    changed file list is noticed too. That setting contacts WordPress.org, so it is off until an admin switches it on.
 *  - Add-ons add their own part (gatecraft_security_scan_parts): Gatecraft Pro compares its files with a list signed
 *    with its release key.
 * Also files that can run code but do not belong, in the plugin folder and in the Gatecraft uploads folder. Any new
 * problem is sent to every Gatecraft admin at once (security_alert() in guard.php).
 * Limit: someone who can change program files could also change this check; it catches the common case of a dropped or
 * edited file, and the alert goes out before anyone thinks to switch it off.
 */

const SCAN_EVERY = 3600;
const SCAN_OPTION = 'gatecraft_security_scan';
const FREE_SUMS_OPTION = 'gatecraft_free_checksums';
const FREE_SUMS_URL = 'https://downloads.wordpress.org/plugin-checksums/gatecraft/';
const RISKY_EXT = '/\.(php\d?|phtml|phar|pht|phps|inc|cgi|pl|py|sh|asp|aspx|jsp|htaccess|user\.ini)$/i';

add_filter('gatecraft_admin_routes', fn(array $r) => array_merge($r, [
    ['GET', '/admin/security', 'a_security_check', 'settings'],
    ['POST', '/admin/security/run', 'a_security_run', 'settings'],
]));
add_filter('gatecraft_admin_pages', fn(array $p) => $p + ['gatecraft-security' => ['Security check', 'gatecraft_admin', '/security']]);
add_filter('gatecraft_worker_jobs', function (array $r) {
    $r['security'] = security_scan_due();
    return $r;
});

/** The file list this copy of Gatecraft was built with (files.json), or [] for a copy that was not built (development). */
function free_file_list(): array
{
    $raw = @file_get_contents(GATECRAFT_DIR . 'files.json'); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local file of this plugin
    $m = $raw !== false ? json_decode($raw, true) : null;
    return is_array($m) && ($m['type'] ?? '') === 'gatecraft-files' && ($m['version'] ?? '') === GATECRAFT_VERSION && is_array($m['files'] ?? null) ? $m['files'] : [];
}

/** WordPress.org's checksums for the installed version, kept per version, when the admin switched the comparison on. */
function free_wporg_checksums(bool $fetch = true): ?array
{
    if (!setting_on('security_check_wporg')) return null;
    $c = get_option(FREE_SUMS_OPTION);
    if (is_array($c) && ($c['version'] ?? '') === GATECRAFT_VERSION && is_array($c['files'] ?? null)) return $c['files'];
    if (!$fetch || !preg_match('/^\d+(\.\d+){2,3}$/', GATECRAFT_VERSION)) return null;
    $res = wp_remote_get(FREE_SUMS_URL . GATECRAFT_VERSION . '.json', ['timeout' => 10, 'redirection' => 1]);
    if (is_wp_error($res) || (int)wp_remote_retrieve_response_code($res) !== 200) return null;
    $d = json_decode((string)wp_remote_retrieve_body($res), true);
    if (!is_array($d['files'] ?? null) || !$d['files']) return null;
    $files = [];
    foreach ($d['files'] as $rel => $h) {
        $list = array_values(array_filter((array)($h['sha256'] ?? null), fn($x) => is_string($x) && preg_match('/^[a-f0-9]{64}$/', $x)));
        if (is_string($rel) && $list) $files[$rel] = $list;
    }
    update_option(FREE_SUMS_OPTION, ['version' => GATECRAFT_VERSION, 'files' => $files], false);
    return $files;
}

/** Every file under a folder (relative paths), never following links. */
function guard_walk(string $root): Generator
{
    if (!is_dir($root)) return;
    $it = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        fn(SplFileInfo $f) => !$f->isLink()
    ), RecursiveIteratorIterator::LEAVES_ONLY);
    $n = 0;
    foreach ($it as $f) {
        if (++$n > 100000) break;
        if ($f->isFile()) yield ltrim(str_replace('\\', '/', substr($f->getPathname(), strlen($root))), '/');
    }
}

/** Compare one plugin folder with its record. $sums: rel => sha256 or [sha256, ...]. Used by add-ons too. */
function guard_compare(string $root, string $label, array $sums, array $allowed, array &$problems): void
{
    foreach ($sums as $rel => $hash) {
        $f = $root . '/' . $rel;
        if (!is_file($f)) { $problems[] = ['missing', "$label/$rel"]; continue; }
        if (!in_array((string)hash_file('sha256', $f), (array)$hash, true)) $problems[] = ['changed', "$label/$rel"];
    }
    foreach (guard_walk($root) as $rel) {
        if (!isset($sums[$rel]) && !isset($allowed[$rel]) && preg_match(RISKY_EXT, $rel)) $problems[] = ['extra', "$label/$rel"];
    }
}

/**
 * Run the comparison. Returns ['at', 'version', 'ok', 'problems' => [[kind, path]], 'count', 'notes' => [text], 'advice' => [text]].
 */
function security_scan(bool $fetch = true): array
{
    $problems = [];
    $notes = [];
    $root = rtrim(GATECRAFT_DIR, '/');
    $sums = free_wporg_checksums($fetch);
    if ($sums === null && setting_on('security_check_wporg')) $notes[] = 'The checksums of Gatecraft ' . GATECRAFT_VERSION . ' could not be fetched from WordPress.org, so the files were compared with the file list of the release instead.';
    $sums ??= free_file_list();
    if ($sums) guard_compare($root, 'gatecraft', $sums, ['files.json' => 1], $problems);
    else {
        // Every release has its file list, so a missing or changed one is reported (a development copy shows it too).
        $problems[] = ['record', 'gatecraft/files.json'];
        $notes[] = 'This copy of Gatecraft has no valid file list, so its files were only checked for files that should not be there. Reinstall Gatecraft from WordPress.org to restore it.';
    }
    if (!$sums) foreach (guard_walk($root) as $rel) if (preg_match(RISKY_EXT, $rel) && !preg_match('#^(gatecraft\.php|uninstall\.php|includes/|templates/|languages/|lib/)#', $rel)) $problems[] = ['extra', "gatecraft/$rel"];
    // Add-ons add their own files: [problems, notes] (Gatecraft Pro: its signed file list).
    foreach ((array)apply_filters('gatecraft_security_scan_parts', [], $fetch) as $part) {
        $problems = array_merge($problems, (array)($part['problems'] ?? []));
        $notes = array_merge($notes, (array)($part['notes'] ?? []));
    }
    // The uploads folder holds pictures only. Its two guard files must stay as Gatecraft wrote them.
    $up = gatecraft_uploads()['dir'];
    foreach (guard_walk($up) as $rel) {
        if ($rel === 'index.php' && trim((string)@file_get_contents("$up/index.php")) === '<?php // Silence is golden.') continue; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local file
        if ($rel === '.htaccess' && str_contains((string)@file_get_contents("$up/.htaccess"), 'Require all denied')) continue; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- same
        if (preg_match(RISKY_EXT, $rel) || preg_match('/\.(svg|html?|xml|js)$/i', $rel)) $problems[] = ['extra', 'uploads/gatecraft/' . $rel];
    }
    $advice = [];
    if (!is_ssl() && !str_starts_with(home_url('/'), 'https://')) $advice[] = 'The site address does not start with https://. Use https so sign-ins and payments cannot be read on the way.';
    if (!staff_2fa_required()) $advice[] = 'Two-step sign-in is not required for staff. Turn it on under Settings > Sign-in and security.';
    if (!setting_on('password_breach_check')) $advice[] = 'New passwords are not checked against known data breaches. Turn this on under Settings > Sign-in and security.';
    if (!setting_on('security_check_wporg')) $advice[] = 'Program files are compared with the file list that came with them. For a stronger check, switch on "Compare program files with WordPress.org" under Settings > Sign-in and security.';
    if (!defined('DISALLOW_FILE_EDIT') || !DISALLOW_FILE_EDIT) $advice[] = 'WordPress lets administrators edit plugin and theme code from the admin. Add define(\'DISALLOW_FILE_EDIT\', true); to wp-config.php so a stolen admin account cannot change program files.';
    if (defined('WP_DEBUG_DISPLAY') && WP_DEBUG_DISPLAY && defined('WP_DEBUG') && WP_DEBUG) $advice[] = 'WordPress shows error details on pages. Set WP_DEBUG_DISPLAY to false in wp-config.php.';
    if (version_compare(PHP_VERSION, '8.2.0', '<')) $advice[] = 'PHP ' . PHP_VERSION . ' no longer gets security fixes. Choose PHP 8.4 or newer in your hosting control panel.';
    $staff = array_map('intval', get_users(['capability__in' => ['gatecraft_manage', 'gatecraft_admin'], 'fields' => 'ID', 'number' => 500]));
    if ($staff) {
        $with = (int)qv('SELECT COUNT(*) FROM {accounts} WHERE totp_enabled = 1 AND user_id IN (' . placeholders($staff) . ')', $staff);
        if (count($staff) > $with) $advice[] = plural(count($staff) - $with, 'admin or manager account') . ' without an authenticator app. They will be asked to set one up when two-step sign-in is required.';
    }
    return ['at' => time(), 'version' => security_scan_version(), 'ok' => !$problems, 'problems' => array_slice($problems, 0, 200), 'count' => count($problems), 'notes' => $notes, 'advice' => $advice];
}

/** What the last check is valid for: the versions installed and whether WordPress.org is compared. */
function security_scan_version(): string
{
    return implode('|', [GATECRAFT_VERSION, defined('GATECRAFT_PRO_VERSION') ? GATECRAFT_PRO_VERSION : '-', setting('security_check_wporg')]);
}

/** Run the check and tell the admins when the list of problems changes. Returns a short status for the worker log. */
function security_scan_run(bool $fetch = true): array
{
    $r = security_scan($fetch);
    $prev = get_option(SCAN_OPTION);
    $sig = hash('sha256', (string)wp_json_encode($r['problems']));
    update_option(SCAN_OPTION, $r + ['sig' => $sig], false);
    if (!$r['ok'] && (is_array($prev) ? (string)($prev['sig'] ?? '') : '') !== $sig) {
        $list = implode("\n", array_map(fn($p) => '- ' . guard_problem_label($p[0]) . ': ' . $p[1], array_slice($r['problems'], 0, 15)));
        security_alert('Program files do not match the release',
            'The security check found ' . plural($r['count'], 'file') . " that do not match this version of Gatecraft:\n$list\n\n"
            . 'If you did not change these files yourself, the site may have been broken into. Open Security check in the Gatecraft admin for what to do.', '/admin/security');
    }
    return ['ok' => $r['ok'], 'problems' => $r['count']];
}

/** Hourly from the Gatecraft worker; never while WordPress is updating plugins. */
function security_scan_due(): string
{
    if (wp_is_maintenance_mode()) return 'skipped';
    $prev = get_option(SCAN_OPTION);
    if (is_array($prev) && time() - (int)($prev['at'] ?? 0) < SCAN_EVERY && ($prev['version'] ?? '') === security_scan_version()) return 'not due';
    try { $r = security_scan_run(); } catch (Throwable $t) { log_debug('security check: ' . $t->getMessage()); return 'failed'; }
    return $r['ok'] ? 'ok' : $r['problems'] . ' problems';
}

function guard_problem_label(string $kind): string
{
    return match ($kind) { 'changed' => 'Changed', 'missing' => 'Missing', 'extra' => 'Should not be here', default => 'Release record cannot be verified' };
}

function a_security_check(): void
{
    $r = get_option(SCAN_OPTION);
    if (!is_array($r) || ($r['version'] ?? '') !== security_scan_version()) {
        security_scan_run();
        $r = get_option(SCAN_OPTION);
    }
    $since = ldate('Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS);
    render('admin/security', ['title' => 'Security check', 'nav' => 'gatecraft-security', 'r' => (array)$r,
        'failed' => (int)qv("SELECT COUNT(*) FROM {audit_log} WHERE action IN ('login.2fa_failed','reauth.failed') AND created_at > ?", [$since]),
        'alerts' => q("SELECT details, created_at FROM {audit_log} WHERE action = 'security.alert' ORDER BY id DESC LIMIT 10")->fetchAll()]);
}

function a_security_run(): void
{
    rate_limit_or_abort('security-run', 20, 3600, (string)current_user()['id']);
    $r = security_scan_run();
    flash($r['ok'] ? 'success' : 'error', $r['ok'] ? 'Checked. Every program file matches the release.' : 'Checked. ' . plural($r['problems'], 'file') . ' need your attention.');
    redirect('/admin/security');
}
