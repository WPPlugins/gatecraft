<?php
declare(strict_types=1);

namespace Gatecraft;

if (!defined('ABSPATH')) exit;

/**
 * Rich text for event descriptions and announcements.
 *
 * The editor is the one WordPress ships (TinyMCE and the Media Library), so uploads go through WordPress's
 * own permission and file-type checks. Content is cleaned twice: when it is saved and again when it is shown.
 * Only a short list of embed hosts is allowed in frames, and only a few media shortcodes are ever run.
 */

/** Hosts that may appear in an iframe. */
const RICH_EMBED_HOSTS = ['www.youtube-nocookie.com', 'www.youtube.com', 'player.vimeo.com'];

/** The tags and attributes allowed in rich text: everything WordPress allows in a post, plus frames from the hosts above. */
function rich_allowed_html(): array
{
    $a = wp_kses_allowed_html('post');
    // WordPress allows <video> and <audio> in posts but not the <source> and <track> tags that carry the file.
    $a['source'] = ['src' => true, 'type' => true, 'media' => true, 'sizes' => true, 'srcset' => true];
    $a['track'] = ['src' => true, 'kind' => true, 'srclang' => true, 'label' => true, 'default' => true];
    $a['iframe'] = ['src' => true, 'width' => true, 'height' => true, 'title' => true, 'allow' => true, 'allowfullscreen' => true,
        'frameborder' => true, 'loading' => true, 'referrerpolicy' => true, 'class' => true];
    return $a;
}

/** Clean HTML for storing. Keeps media shortcodes and plain URLs as they are. */
function rich_clean(string $html): string
{
    $html = (string)preg_replace('#<(script|style|noscript|template)\b[^>]*>.*?</\1\s*>#is', '', str_replace("\r\n", "\n", $html)); // the tags and what is inside them
    $html = wp_kses($html, rich_allowed_html());
    // Any frame that is not from an allowed host is removed, whatever its other attributes say.
    $html = (string)preg_replace('#</iframe\s*>#i', '', $html);
    return (string)preg_replace_callback('#<iframe\b[^>]*>#i', function (array $m): string {
        // Read the real src attribute, the way a browser does (the first one wins), so a "src=" written inside
        // another attribute's quoted value cannot stand in for it.
        preg_match_all('/\s([^\s=\/>"\']+)(?:\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>"\']+))?/', substr($m[0], 7), $attrs, PREG_SET_ORDER);
        $src = null;
        foreach ($attrs as $a) {
            if (strtolower($a[1]) !== 'src') continue;
            $src = trim($a[2] ?? '', '"\'');
            break;
        }
        if ($src === null) return '';
        $u = wp_parse_url(html_entity_decode($src, ENT_QUOTES, 'UTF-8'));
        return ($u['scheme'] ?? '') === 'https' && in_array(strtolower((string)($u['host'] ?? '')), RICH_EMBED_HOSTS, true) ? $m[0] . '</iframe>' : '';
    }, $html);
}

/** A YouTube or Vimeo link as a privacy-friendly player. No request is made to either site to build it. */
function rich_embed_iframe(string $url): ?string
{
    $u = wp_parse_url(trim($url));
    $host = strtolower((string)($u['host'] ?? ''));
    $path = (string)($u['path'] ?? '');
    $src = null;
    $title = 'Video';
    if (in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'youtu.be'], true)) {
        $id = null;
        if ($host === 'youtu.be') $id = ltrim($path, '/');
        elseif ($path === '/watch' && !str_contains((string)($u['query'] ?? ''), "\0")) { parse_str((string)($u['query'] ?? ''), $q); $id = (string)($q['v'] ?? ''); }
        elseif (preg_match('#^/(?:embed|shorts|live|v)/([^/?]+)#', $path, $m)) $id = $m[1];
        if ($id !== null && preg_match('/^[A-Za-z0-9_-]{11}$/', $id)) { $src = 'https://www.youtube-nocookie.com/embed/' . $id; $title = 'YouTube video'; }
    } elseif (in_array($host, ['vimeo.com', 'www.vimeo.com', 'player.vimeo.com'], true) && preg_match('#^/(?:video/)?(\d{4,12})(?:/([a-f0-9]{6,16}))?/?$#', $path, $m)) {
        $src = 'https://player.vimeo.com/video/' . $m[1] . (!empty($m[2]) ? '?h=' . $m[2] : '');
        $title = 'Vimeo video';
    }
    if (!$src) return null;
    return '<div class="rich-embed"><iframe src="' . esc_url($src) . '" title="' . esc_attr($title) . '" width="640" height="360" loading="lazy" frameborder="0" '
        . 'allow="accelerometer; encrypted-media; picture-in-picture; fullscreen" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe></div>';
}

/** Run only the media shortcodes WordPress's editor inserts. Every other shortcode is left as plain text. */
function rich_media_shortcodes(string $html): string
{
    if (!str_contains($html, '[')) return $html;
    $re = get_shortcode_regex(['video', 'audio', 'caption', 'gallery']);
    $native = static fn() => 'html5'; // plain <video> and <audio>, no extra scripts on the page
    add_filter('wp_video_shortcode_library', $native);
    add_filter('wp_audio_shortcode_library', $native);
    add_filter('use_default_gallery_style', '__return_false');
    try {
        return (string)preg_replace_callback('/' . $re . '/', static fn(array $m): string => do_shortcode($m[0], true), $html);
    } finally {
        remove_filter('wp_video_shortcode_library', $native);
        remove_filter('wp_audio_shortcode_library', $native);
        remove_filter('use_default_gallery_style', '__return_false');
    }
}

/**
 * HTML ready to print. Plain text written before the editor existed works too: line breaks become paragraphs.
 * A video link on its own line becomes a player.
 */
function rich_render(?string $html): string
{
    $html = trim((string)$html);
    if ($html === '') return '';
    $html = wpautop($html);
    $html = shortcode_unautop($html);
    $html = (string)preg_replace_callback('#<p>\s*(?:\[embed[^\]]*\]\s*)?(https?://[^\s<\]"]+)\s*(?:\[/embed\]\s*)?</p>#i',
        static fn(array $m): string => rich_embed_iframe(html_entity_decode($m[1], ENT_QUOTES, 'UTF-8')) ?? $m[0], $html);
    $html = rich_media_shortcodes($html);
    $html = rich_clean($html);
    return wp_filter_content_tags($html, 'gatecraft_rich');
}

/** Plain text of a rich field, for meta descriptions and previews. */
function rich_excerpt(?string $html, int $max = 160): string
{
    $t = wp_strip_all_tags(strip_shortcodes((string)$html));
    $t = trim((string)preg_replace('/\s+/u', ' ', html_entity_decode($t, ENT_QUOTES, 'UTF-8')));
    return mb_strlen($t) > $max ? rtrim(mb_substr($t, 0, $max - 1)) . '…' : $t;
}

/** The editor itself. Full toolbar and Media Library for descriptions; a small one for announcements. */
function rich_editor(string $id, string $name, ?string $value, bool $full = true, int $height = 320): void
{
    $canMedia = $full && current_user_can('upload_files');
    wp_editor((string)$value, $id, [
        'textarea_name' => $name,
        'media_buttons' => $canMedia,
        'drag_drop_upload' => $canMedia,
        'editor_height' => $height,
        'teeny' => !$full,
        'quicktags' => $full ? true : ['buttons' => 'strong,em,link,ul,ol,li'],
        'tinymce' => $full
            ? ['wordpress_adv_hidden' => false, 'toolbar1' => 'formatselect,bold,italic,underline,strikethrough,bullist,numlist,blockquote,alignleft,aligncenter,alignright,link,unlink,hr',
               'toolbar2' => 'forecolor,pastetext,removeformat,charmap,outdent,indent,undo,redo,wp_help', 'toolbar3' => '', 'toolbar4' => '']
            : ['toolbar1' => 'bold,italic,bullist,numlist,link,unlink,removeformat,undo,redo', 'toolbar2' => ''],
    ]);
}
