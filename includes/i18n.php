<?php
declare(strict_types=1);

namespace Gatecraft;

if (!defined('ABSPATH')) exit;

/*
 * Languages.
 *
 * Pages are written in English. When another language is active, the finished HTML is translated on its way out:
 * text between tags and the readable attributes (placeholder, title, aria-label, alt, button values, confirm texts)
 * are looked up as exact phrases, then as patterns for phrases with a value inside them ("3 tickets left"). Anything
 * not found stays in English, so a missing phrase never breaks a page. Text that people type (event titles,
 * descriptions, venue names) is left alone unless it happens to be an exact phrase; anything inside an element marked
 * translate="no" is never touched.
 *
 * The phrases are standard WordPress translations (gettext), in the text domain "gatecraft" (and "gatecraft-pro" for
 * the add-on). Every phrase is listed in includes/i18n-strings.php, so wp i18n make-pot, translate.wordpress.org and
 * Loco Translate find it; patterns are in includes/i18n-catalogue.php. bin/i18n rebuilds the files. For each language
 * the files are read in this order, the first one that has a phrase wins:
 *   1. wp-content/languages/loco/plugins/<domain>-<locale>.mo (Loco Translate's custom translations)
 *   2. wp-content/languages/plugins/<domain>-<locale>.mo (WordPress.org language packs)
 *   3. the plugin's own languages/<domain>-<locale>.mo (Japanese ships with the plugin)
 * (WordPress uses the faster .l10n.php file beside a .mo when there is one.)
 *
 * Language codes: "en", "ja", or another WordPress locale such as "de_DE". Which language a page uses, first match wins:
 *   1. ?lang=xx in the address (also remembered, see 2 and 3)
 *   2. the signed-in person's own choice
 *   3. the visitor's choice, remembered in a cookie
 *   4. on public pages for one event or booking: that event's language
 *   5. the site's default language (set under Settings > Regional, or else the WordPress site language when Gatecraft
 *      has that translation)
 */

/** The languages that are always known by name. Others are named from the table in language_name(). */
const GATECRAFT_LANGUAGES = ['en' => 'English', 'ja' => '日本語'];

add_filter('gatecraft_setting_defaults', fn(array $d) => $d + ['language_default' => '', 'language_ja' => '0', 'languages_on' => '', 'language_switcher' => '1']);
add_filter('gatecraft_setting_rules', function (array $r, string $tab) {
    if ($tab !== 'regional') return $r;
    return $r + ['language_default' => ['enum', array_merge([''], array_keys(languages_installed()))], 'languages_on' => ['langs'], 'language_switcher' => ['bool']];
}, 10, 2);

/** A language code Gatecraft can store: "en", "ja" or a WordPress locale such as "pt_BR" or "de_DE_formal". */
function language_code_ok($c): bool
{
    return is_string($c) && strlen($c) <= 20 && (bool)preg_match('/^[a-z]{2,3}(_[A-Z]{2}(_[a-z0-9]+)?)?$/', $c);
}

/** The WordPress locale of a language code. */
function language_locale(string $lang): string
{
    return $lang === 'en' ? 'en_US' : $lang;
}

/** For the lang attribute of HTML: "de-DE". */
function language_bcp47(string $lang): string
{
    return str_replace('_', '-', preg_replace('/_(formal|informal)$/', '', $lang) ?? $lang);
}

/** Native names of common languages, for menus. Anything else shows its code. */
function language_name(string $lang): string
{
    static $names = [
        'en' => 'English', 'ja' => '日本語', 'de_DE' => 'Deutsch', 'de_DE_formal' => 'Deutsch (Sie)', 'de_CH' => 'Deutsch (Schweiz)', 'de_AT' => 'Deutsch (Österreich)',
        'fr_FR' => 'Français', 'fr_CA' => 'Français (Canada)', 'fr_BE' => 'Français (Belgique)', 'es_ES' => 'Español', 'es_MX' => 'Español (México)', 'it_IT' => 'Italiano',
        'nl_NL' => 'Nederlands', 'nl_NL_formal' => 'Nederlands (formeel)', 'nl_BE' => 'Nederlands (België)', 'pt_PT' => 'Português', 'pt_BR' => 'Português do Brasil',
        'pl_PL' => 'Polski', 'sv_SE' => 'Svenska', 'da_DK' => 'Dansk', 'nb_NO' => 'Norsk bokmål', 'fi' => 'Suomi', 'cs_CZ' => 'Čeština', 'sk_SK' => 'Slovenčina',
        'hu_HU' => 'Magyar', 'ro_RO' => 'Română', 'el' => 'Ελληνικά', 'tr_TR' => 'Türkçe', 'ru_RU' => 'Русский', 'uk' => 'Українська', 'he_IL' => 'עברית',
        'ar' => 'العربية', 'hi_IN' => 'हिन्दी', 'th' => 'ไทย', 'vi' => 'Tiếng Việt', 'id_ID' => 'Bahasa Indonesia', 'ms_MY' => 'Bahasa Melayu',
        'ko_KR' => '한국어', 'zh_CN' => '简体中文', 'zh_TW' => '繁體中文', 'zh_HK' => '香港中文', 'en_GB' => 'English (UK)', 'en_AU' => 'English (Australia)', 'en_CA' => 'English (Canada)',
    ];
    return $names[$lang] ?? $lang;
}

/** Text domains and the folder each plugin keeps its own translations in. Gatecraft Pro adds its own. */
function i18n_domains(): array
{
    return (array)apply_filters('gatecraft_text_domains', ['gatecraft' => GATECRAFT_DIR . 'languages/']);
}

/** Translation files of one domain and locale, best first (see the top of this file). */
function i18n_files(string $domain, string $dir, string $locale): array
{
    $out = [];
    foreach ([WP_LANG_DIR . '/loco/plugins/', WP_LANG_DIR . '/plugins/', $dir] as $base) {
        $mo = $base . $domain . '-' . $locale . '.mo';
        if (is_file($mo) || is_file(substr($mo, 0, -3) . '.l10n.php')) $out[] = $mo;
    }
    return $out;
}

/**
 * Every language with a Gatecraft translation on this site: English, plus each locale that has a "gatecraft" file in
 * one of the three places. Add-ons can add languages with the gatecraft_language_installed filter.
 */
function languages_installed(): array
{
    static $found = null;
    if ($found !== null) return $found;
    // Kept for an hour (and cleared when plugins or translations are updated), so pages do not scan folders every time.
    $c = get_transient('gatecraft_languages');
    if (is_array($c) && isset($c['en'])) return $found = $c;
    $found = ['en' => language_name('en')];
    foreach ([WP_LANG_DIR . '/loco/plugins/', WP_LANG_DIR . '/plugins/', GATECRAFT_DIR . 'languages/'] as $base) {
        foreach (array_merge((array)glob($base . 'gatecraft-*.mo'), (array)glob($base . 'gatecraft-*.l10n.php')) as $f) {
            if (!preg_match('/^gatecraft-(.+?)\.(mo|l10n\.php)$/', basename((string)$f), $m)) continue;
            $code = $m[1] === 'en_US' ? 'en' : $m[1];
            if (language_code_ok($code)) $found[$code] = language_name($code);
        }
    }
    foreach (['ja', 'ko_KR', 'zh_CN', 'zh_TW', 'de_DE', 'fr_FR', 'es_ES'] as $c) {
        if (!isset($found[$c]) && apply_filters('gatecraft_language_installed', false, $c)) $found[$c] = language_name($c);
    }
    set_transient('gatecraft_languages', $found, HOUR_IN_SECONDS);
    return $found;
}

add_action('upgrader_process_complete', fn() => delete_transient('gatecraft_languages'));

/** True when a language's translation is on this site. English is built in. */
function language_installed(string $lang): bool
{
    return isset(languages_installed()[$lang]);
}

/** Languages people can choose on this site: English, and every installed language an admin switched on. */
function languages_enabled(): array
{
    $out = ['en' => language_name('en')];
    $on = array_filter(explode(',', setting('languages_on')));
    if (setting_on('language_ja')) $on[] = 'ja'; // the setting from before other languages could be added
    foreach (languages_installed() as $code => $name) if ($code !== 'en' && in_array($code, $on, true)) $out[$code] = $name;
    return $out;
}

function language_valid($l): bool
{
    return is_string($l) && isset(languages_enabled()[$l]);
}

/** A code as sent in an address or a cookie (case and separator may differ), matched to an enabled language, or null. */
function language_pick($raw): ?string
{
    if (!is_string($raw) || $raw === '' || strlen($raw) > 20) return null;
    $k = strtolower(str_replace('-', '_', $raw));
    foreach (array_keys(languages_enabled()) as $code) if (strtolower($code) === $k) return $code;
    return null;
}

/** The site default: the setting, else the WordPress site language when it is enabled here, else English. */
function language_default(): string
{
    $d = setting('language_default');
    if (language_valid($d)) return $d;
    if ($d === '') {
        $site = get_locale();
        $code = $site === 'en_US' ? 'en' : $site;
        if (language_valid($code)) return $code;
    }
    return 'en';
}

/** Set by a public page about one event or booking, so its language applies when the visitor has not chosen one. */
function language_context($lang = null, bool $set = false): ?string
{
    static $ctx = null;
    if ($set) $ctx = language_valid($lang) ? $lang : null;
    return $ctx;
}

/** A forced language for work done outside a page (emails to a buyer or a staff member). */
function language_force(?string $lang = null, bool $set = false): ?string
{
    static $f = null;
    if ($set) $f = $lang !== null && language_installed($lang) ? $lang : null;
    return $f;
}

/** Run $fn with a language active, for example to build an email in the recipient's language. */
function with_language(?string $lang, callable $fn)
{
    $before = language_force();
    language_force(language_valid($lang) ? $lang : language_default(), true);
    try {
        return $fn();
    } finally {
        language_force($before, true);
    }
}

function current_language(): string
{
    if (($f = language_force()) !== null) return $f;
    if (count(languages_enabled()) < 2) return 'en';
    static $chosen = false, $asked = false;
    if ($chosen === false) {
        $chosen = null;
        // ?lang= is a display choice for this browser, matched against the enabled languages (language_pick()). It is
        // saved on the signed-in account only when the link carries our nonce (language_save_from_link()).
        $q = isset($_GET['lang']) && is_string($_GET['lang']) ? language_pick(sanitize_text_field(wp_unslash($_GET['lang']))) : null; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display choice for this browser; the account is only changed after the nonce check in language_save_from_link()
        if ($q !== null) {
            $chosen = $q; $asked = true;
            language_remember($q);
            language_save_from_link($q);
        } else {
            $u = PHP_SAPI === 'cli' ? null : current_user();
            $pref = $u ? user_language((int)$u['id']) : null;
            $cookie = $GLOBALS['gatecraft_lang_chosen'] ?? (isset($_COOKIE['gc_lang']) && is_string($_COOKIE['gc_lang']) ? language_pick(sanitize_text_field(wp_unslash($_COOKIE['gc_lang']))) : null);
            if (language_valid($pref)) $chosen = $pref;
            elseif (language_valid($cookie)) $chosen = $cookie;
        }
    }
    // A WordPress post or page that a multilingual plugin (Gatecraft Pro reads Polylang and WPML) put in a language: Gatecraft
    // content in it (block or shortcode) follows the page, which its switcher changes, unless the address asks for a language.
    if (!$asked && ($page = language_of_page()) !== null) return $page;
    if ($chosen !== null) return $chosen;
    $ctx = language_context();
    return $ctx ?? language_default();
}

/**
 * The language of the WordPress post or page being shown, from a multilingual plugin, or null. Never on Gatecraft's own
 * pages (event, booking, ticket, transfer, checkout, account): there the buyer's choice and the booking's language count.
 */
function language_of_page(): ?string
{
    if (is_admin() || !did_action('wp') || (string)get_query_var('gatecraft_path') !== '' || !is_singular()) return null;
    return language_pick(apply_filters('gatecraft_page_language', null));
}

/** Remember a visitor's choice in a cookie in their browser. */
function language_remember(string $lang): void
{
    if (PHP_SAPI !== 'cli' && !headers_sent()) {
        setcookie('gc_lang', $lang, ['expires' => time() + 365 * 86400, 'path' => '/', 'secure' => is_https(), 'httponly' => false, 'samesite' => 'Lax']);
    }
    $GLOBALS['gatecraft_lang_chosen'] = $lang;
}

/** Save a language chosen from a language link on the signed-in account. The link must carry a valid nonce. */
function language_save_from_link(string $lang): void
{
    if (PHP_SAPI === 'cli' || !is_user_logged_in()) return;
    // 1. The nonce, on its own. Without it the account is not changed.
    $nonce = isset($_GET['_gclang']) ? sanitize_text_field(wp_unslash($_GET['_gclang'])) : '';
    if (!wp_verify_nonce($nonce, 'gatecraft_lang')) return;
    // 2. Then the change, for the person's own account only.
    $u = current_user();
    if ($u && language_valid($lang) && user_language((int)$u['id']) !== $lang) user_language_set((int)$u['id'], $lang);
}

function is_https_request(): bool
{
    return is_ssl();
}

/** The language a person chose for themselves, or null. */
function user_language(int $userId): ?string
{
    try {
        $v = qv('SELECT language FROM {' . user_language_table() . '} WHERE ' . user_language_key() . ' = ?', [$userId]);
    } catch (\Throwable $e) {
        return null; // before the upgrade that adds the column
    }
    return is_string($v) && $v !== '' ? $v : null;
}

function user_language_set(int $userId, ?string $lang): void
{
    $lang = $lang !== null && language_installed($lang) ? $lang : null;
    try {
        q('UPDATE {' . user_language_table() . '} SET language = ? WHERE ' . user_language_key() . ' = ?', [$lang, $userId]);
    } catch (\Throwable $e) {
        // The column arrives with the database upgrade; nothing to remember until then.
    }
}

/** The language a staff member or buyer chose, looked up by email, else the site default. */
function user_language_by_email(string $email): string
{
    try {
        $v = qv('SELECT a.language FROM {accounts} a JOIN {wpusers} u ON u.ID = a.user_id WHERE u.user_email = ?', [$email]);
    } catch (\Throwable $e) {
        $v = null;
    }
    return is_string($v) && language_valid($v) ? $v : language_default();
}

function user_language_table(): string
{
    return 'accounts';
}

function user_language_key(): string
{
    return 'user_id';
}

/**
 * The language menu: in the page header for visitors (when the switcher is on), and on the account page and in the
 * admin for signed-in people ($force). Empty on a one-language site.
 */
function language_menu(bool $force = false): string
{
    return (string)apply_filters('gatecraft_language_menu', language_menu_html($force), $force);
}

/** A link to the current page in another language. */
function language_link_url(string $lang): string
{
    $q = get_all();
    unset($q['lang'], $q['_gclang']);
    $q['lang'] = $lang;
    // Signed in: the link may also save the choice on the account, so it carries a nonce (checked in language_save_from_link()).
    if (is_user_logged_in()) $q['_gclang'] = wp_create_nonce('gatecraft_lang');
    return gatecraft_current_path() . '?' . http_build_query($q);
}

function language_menu_html(bool $force = false): string
{
    $langs = languages_enabled();
    if (count($langs) < 2 || (!$force && !setting_on('language_switcher'))) return '';
    $cur = current_language();
    $out = '<nav class="lang-switch" aria-label="Language" translate="no">';
    foreach ($langs as $k => $name) {
        $tag = language_bcp47($k);
        $label = '<span class="ls-long">' . e($name) . '</span><span class="ls-short" aria-hidden="true">' . e(strtoupper(explode('_', $k)[0])) . '</span>';
        $out .= $k === $cur ? '<span class="lang-on" lang="' . e($tag) . '" aria-current="true" aria-label="' . e($name) . '">' . $label . '</span>'
            : '<a href="' . e(language_link_url($k)) . '" lang="' . e($tag) . '" hreflang="' . e($tag) . '" rel="nofollow" aria-label="' . e($name) . '">' . $label . '</a>';
    }
    return $out . '</nav>';
}

/** Choices for a language select: the languages switched on here. $inherit adds an empty "use the default" option. */
function language_options(string $inherit = ''): array
{
    $o = $inherit !== '' ? ['' => $inherit] : [];
    return $o + languages_enabled();
}

// ---------------------------------------------------------------- dates

/** ldate() for dates people read, in time zone $tz (default the site's): month and weekday names follow the language. */
function ldate_h(string $format, ?int $ts = null, ?\DateTimeZone $tz = null): string
{
    $ts ??= time();
    $d = (new \DateTimeImmutable('@' . $ts))->setTimezone($tz ?? wp_timezone());
    $ldate = fn(string $f) => $d->format($f);
    if (current_language() !== 'ja') return $ldate($format);
    static $map = ['j M Y' => 'Y年n月j日', 'j M' => 'n月j日', 'M' => 'n月', 'F Y' => 'Y年n月', 'g:i a' => 'A g:i'];
    $format = $map[$format] ?? $format;
    $days = ['日', '月', '火', '水', '木', '金', '土'];
    $w = (int)$ldate('w');
    $out = '';
    $len = strlen($format);
    for ($i = 0; $i < $len; $i++) {
        $c = $format[$i];
        if ($c === '\\' && $i + 1 < $len) { $out .= $format[++$i]; continue; }
        $out .= match ($c) {
            'D' => $days[$w],
            'l' => $days[$w] . '曜日',
            'M', 'F' => $ldate('n') . '月',
            'A', 'a' => (int)$ldate('G') < 12 ? '午前' : '午後',
            default => ctype_alpha($c) ? $ldate($c) : $c,
        };
    }
    return $out;
}

// ---------------------------------------------------------------- translation

/**
 * The translations of one language, loaded once per request: each domain's files under a private domain name
 * ("gatecraft@de_DE"), so one page can build an email in another language without switching the whole site.
 * Returns the loaded domain names, best first.
 */
function i18n_loaded(string $lang): array
{
    static $loaded = [];
    if (isset($loaded[$lang])) return $loaded[$lang];
    $out = [];
    $locale = language_locale($lang);
    foreach (i18n_domains() as $domain => $dir) {
        $files = i18n_files((string)$domain, (string)$dir, $locale);
        if (!$files) continue;
        $name = $domain . '@' . $locale;
        // Loaded best last: WordPress merges a domain's files, and an entry already loaded is kept.
        foreach ($files as $f) load_textdomain($name, $f, $locale);
        $out[] = $name;
    }
    return $loaded[$lang] = $out;
}

/** One phrase in a language from the gettext files, or null when no file has it. */
function i18n_lookup(string $text, string $lang): ?string
{
    // The translation controller tells a missing phrase (false) from one translated to the same words ("Excel").
    $locale = language_locale($lang);
    foreach (i18n_loaded($lang) as $name) {
        $tr = \WP_Translation_Controller::get_instance()->translate($text, '', $name, $locale);
        if (is_string($tr) && $tr !== '') return $tr;
    }
    return null;
}

/** The English patterns of every plugin: [regex, sentence with %1$s, a piece of text the English must contain, translated values, order]. */
function i18n_catalogue(): array
{
    static $c = null;
    if ($c !== null) return $c;
    $c = (array)apply_filters('gatecraft_i18n_catalogue', (array)include __DIR__ . '/i18n-catalogue.php');
    $c += ['patterns' => [], 'js' => []];
    $c['js'] += ['phrases' => [], 'patterns' => []];
    // One order across the plugins (the fifth value): a specific sentence is tried before a general one.
    usort($c['patterns'], fn($a, $b) => ($a[4] ?? PHP_INT_MAX) <=> ($b[4] ?? PHP_INT_MAX));
    return $c;
}

/** Phrases and patterns that add-ons give the old way (gatecraft_dictionary), looked up after the gettext files. */
function i18n_dictionary(string $lang): array
{
    static $cache = [];
    if (isset($cache[$lang])) return $cache[$lang];
    $d = $lang === 'en' ? [] : (array)apply_filters('gatecraft_dictionary', [], $lang);
    $d += ['phrases' => [], 'patterns' => []];
    $phrases = [];
    foreach ($d['phrases'] as $en => $tr) $phrases[i18n_norm((string)$en)] = (string)$tr;
    return $cache[$lang] = ['phrases' => $phrases, 'patterns' => (array)$d['patterns']];
}

function i18n_norm(string $s): string
{
    return trim((string)preg_replace('/\s+/u', ' ', $s));
}

/** Put the values into a translated sentence: %n$s is the n-th value, translated itself when n is in $translated. */
function i18n_fill(string $sentence, array $m, array $translated, string $lang): string
{
    return (string)preg_replace_callback('/%(\d+)\$s/', function ($r) use ($m, $translated, $lang) {
        $v = (string)($m[(int)$r[1]] ?? '');
        return in_array((int)$r[1], $translated, true) ? t($v, $lang) : $v;
    }, $sentence);
}

/** Translate one phrase. Returns it unchanged when there is nothing to do. */
function t(string $s, ?string $lang = null): string
{
    $lang ??= current_language();
    if ($lang === 'en' || $s === '') return $s;
    $key = i18n_norm($s);
    if ($key === '' || !preg_match('/[A-Za-z]{2}/', $key)) return $s;
    static $memo = [];
    if (isset($memo[$lang][$key])) return $memo[$lang][$key] === false ? $s : $memo[$lang][$key];
    $tr = i18n_lookup($key, $lang);
    if ($tr !== null) return $memo[$lang][$key] = $tr;
    // Patterns: the English sentence is matched, and its translation filled with the values from the match.
    foreach (i18n_catalogue()['patterns'] as $p) {
        [$re, $sentence, $needle, $translated] = $p + [2 => '', 3 => []];
        if ($needle !== '' && !str_contains($key, $needle)) continue;
        if (!preg_match($re, $key, $m)) continue;
        $tr = i18n_lookup($sentence, $lang);
        if ($tr === null) break; // this language has no translation of the sentence: keep the English
        return $memo[$lang][$key] = i18n_fill($tr, $m, (array)$translated, $lang);
    }
    // Add-ons that still give their phrases the old way.
    $d = i18n_dictionary($lang);
    if (isset($d['phrases'][$key])) return $memo[$lang][$key] = $d['phrases'][$key];
    foreach ($d['patterns'] as $p) {
        [$re, $rep] = $p;
        $needle = $p[2] ?? '';
        if ($needle !== '' && !str_contains($key, $needle)) continue;
        if (!preg_match($re, $key, $m)) continue;
        $out = (string)preg_replace_callback('/\$(\d+)|\{(\d+)\}/', function ($r) use ($m, $lang) {
            if ($r[1] !== '') return $m[(int)$r[1]] ?? '';
            return t($m[(int)$r[2]] ?? '', $lang);
        }, $rep);
        return $memo[$lang][$key] = $out;
    }
    $memo[$lang][$key] = false;
    return $s;
}

/** Translate a text node, keeping its surrounding spaces and HTML entities intact. */
function i18n_text(string $raw, string $lang): string
{
    if (!preg_match('/[A-Za-z]/', $raw)) return $raw;
    $plain = html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $tr = t($plain, $lang);
    if ($tr === $plain) return $raw;
    preg_match('/^\s*/u', $plain, $a);
    preg_match('/\s*$/u', $plain, $b);
    return $a[0] . htmlspecialchars($tr, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8', false) . $b[0];
}

/** Translate a page of HTML into the current language. */
function i18n_html(string $html, ?string $lang = null): string
{
    $lang ??= current_language();
    if ($lang === 'en' || $html === '') return $html;
    $parts = preg_split('/(<!--.*?-->|<[^>]*>)/s', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
    if ($parts === false) return $html;
    $skip = 0;          // inside script, style, textarea, pre or code
    $skipTag = '';
    $noDepth = [];      // stack of element names opened with translate="no"
    $stack = [];
    static $void = ['area' => 1, 'base' => 1, 'br' => 1, 'col' => 1, 'embed' => 1, 'hr' => 1, 'img' => 1, 'input' => 1, 'link' => 1, 'meta' => 1, 'source' => 1, 'track' => 1, 'wbr' => 1];
    $out = '';
    foreach ($parts as $i => $p) {
        if ($p === '') continue;
        if ($i % 2 === 0) { // text
            $out .= ($skip || $noDepth) ? $p : i18n_text($p, $lang);
            continue;
        }
        if (str_starts_with($p, '<!--')) { $out .= $p; continue; }
        if (!preg_match('#^<(/?)([a-zA-Z][a-zA-Z0-9-]*)#', $p, $m)) { $out .= $p; continue; }
        $close = $m[1] === '/';
        $tag = strtolower($m[2]);
        if ($skip) {
            if ($close && $tag === $skipTag) { $skip = 0; $skipTag = ''; }
            $out .= $p;
            continue;
        }
        if ($close) {
            // Pop to the matching element (tolerates unclosed p, li and similar).
            for ($k = count($stack) - 1; $k >= 0; $k--) {
                if ($stack[$k] === $tag) { $stack = array_slice($stack, 0, $k); break; }
            }
            while ($noDepth && end($noDepth) > count($stack)) array_pop($noDepth);
            $out .= $p;
            continue;
        }
        if ($tag === 'html') $p = (string)preg_replace('/\blang="[^"]*"/', 'lang="' . language_bcp47($lang) . '"', $p);
        $selfClose = isset($void[$tag]) || str_ends_with($p, '/>');
        $no = (bool)preg_match('/\btranslate="no"|\bclass="[^"]*\bnotranslate\b/', $p);
        if (!$no && !$noDepth) $p = i18n_attrs($p, $tag, $lang);
        $out .= $p;
        if (in_array($tag, ['script', 'style', 'textarea', 'pre', 'code', 'svg'], true) && !$selfClose) { $skip = 1; $skipTag = $tag; continue; }
        if ($selfClose) continue;
        $stack[] = $tag;
        if ($no) $noDepth[] = count($stack);
    }
    return $out;
}

/** The readable attributes of one tag. */
function i18n_attrs(string $tagHtml, string $tag, string $lang): string
{
    static $attrs = ['placeholder', 'title', 'aria-label', 'alt', 'data-confirm', 'data-confirm-title', 'data-confirm-ok', 'data-confirm-cancel',
        'data-label-pay', 'data-label-approval', 'data-label-free', 'data-label-offline', 'data-busy', 'data-empty', 'data-copied', 'data-hint', 'data-tip', 'label'];
    return (string)preg_replace_callback('/\s(' . implode('|', array_map('preg_quote', $attrs)) . '|value|data-confirm-facts)="([^"]*)"/', function ($m) use ($tag, $tagHtml, $lang) {
        $name = $m[1];
        if ($name === 'value') {
            // Only the words on buttons, never form data.
            if (!($tag === 'input' && preg_match('/\btype="(submit|button|reset)"/i', $tagHtml))) return $m[0];
        }
        $v = html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if ($name === 'data-confirm-facts') {
            // "Label::value||Label::value": translate the labels only.
            $v = implode('||', array_map(function ($pair) use ($lang) {
                $kv = explode('::', $pair, 2);
                return count($kv) === 2 ? t($kv[0], $lang) . '::' . $kv[1] : $pair;
            }, explode('||', $v)));
        } else {
            $v = t($v, $lang);
        }
        return ' ' . $name . '="' . htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8', false) . '"';
    }, $tagHtml);
}

/** Translate the readable strings in a JSON reply (errors, labels) before it is sent. */
function i18n_json(array $data): array
{
    if (current_language() === 'en') return $data;
    foreach (['error', 'message', 'tax_label', 'code_error', 'label', 'title', 'status'] as $k) {
        if (isset($data[$k]) && is_string($data[$k])) $data[$k] = t($data[$k]);
    }
    if (($data['total'] ?? null) === 'Free') $data['total'] = t('Free');
    return $data;
}

/** Phrases the browser scripts need, added before the given script with wp_add_inline_script() (window.gcI18n). */
function i18n_attach_script(string $handle): void
{
    $lang = current_language();
    if ($lang === 'en') return;
    $js = i18n_catalogue()['js'];
    $phrases = [];
    foreach ($js['phrases'] as $en) if (($tr = i18n_lookup((string)$en, $lang)) !== null) $phrases[(string)$en] = $tr;
    $patterns = [];
    foreach ($js['patterns'] as [$re, $sentence]) {
        // The scripts fill {n} with the n-th value (translated when it is a known phrase).
        if (($tr = i18n_lookup((string)$sentence, $lang)) !== null) $patterns[] = [(string)$re, (string)preg_replace('/%(\d+)\$s/', '{$1}', $tr)];
    }
    if (!$phrases && !$patterns) return;
    $json = wp_json_encode(['lang' => $lang, 'phrases' => (object)$phrases, 'patterns' => $patterns], JSON_HEX_TAG | JSON_HEX_AMP);
    if ($json) wp_add_inline_script($handle, 'window.gcI18n=' . $json . ';', 'before');
}
