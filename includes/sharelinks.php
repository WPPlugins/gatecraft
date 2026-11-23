<?php
declare(strict_types=1);

namespace Gatecraft;

if (!defined('ABSPATH')) exit;

/*
 * Share buttons on public event pages and booking pages (same as the Business Edition, src/channels.php).
 * Plain links: no outside script is loaded and nothing is sent anywhere until a visitor taps one.
 * Only public, published events get them: an unlisted event's private address is never put into a share link.
 * Settings, Site text and messages, Footer and contact: LINE, and WhatsApp, Facebook, X, email and copy link,
 * each Automatic (LINE in Japan, the others outside Japan), Shown or Hidden. "In Japan" means the site sells in yen.
 */

function share_site_in_japan(): bool
{
    return strtoupper((string)cfg('currency', 'JPY')) === 'JPY';
}

function line_share_on(): bool
{
    $v = (string)setting('share_line');
    return $v === 'auto' || $v === '' ? share_site_in_japan() : $v === '1';
}

function share_more_on(): bool
{
    $v = (string)setting('share_more');
    return $v === 'auto' || $v === '' ? !share_site_in_japan() : $v === '1';
}

function share_any_on(): bool
{
    return line_share_on() || share_more_on();
}

/** True when an event may be shared: published and public. */
function share_event_ok(array $ev): bool
{
    return ($ev['status'] ?? '') === 'published' && ($ev['visibility'] ?? 'public') === 'public';
}

/** The LINE button: LINE's own share page, opened as a plain link. $url is an absolute address on this site. */
function line_share_button(string $url, string $label = 'Share on LINE', string $class = 'btn-sm'): string
{
    if (!line_share_on()) return '';
    return '<a class="btn btn-line ' . e($class) . '" href="' . e('https://social-plugins.line.me/lineit/share?url=' . rawurlencode($url)) . '" target="_blank" rel="noopener noreferrer">'
        . '<svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12 3C6.5 3 2 6.6 2 11c0 3.9 3.5 7.2 8.3 7.9.3.1.8.2.9.5.1.3.1.7 0 1l-.1.9c0 .3-.2 1 .9.5s5.9-3.5 8-6c1.4-1.6 2-3.2 2-4.9C22 6.6 17.5 3 12 3Zm-3.6 10.6H6.4c-.3 0-.5-.2-.5-.5V8.9c0-.3.2-.5.5-.5s.5.2.5.5v3.7h1.5c.3 0 .5.2.5.5s-.2.5-.5.5Zm2-.5c0 .3-.2.5-.5.5s-.5-.2-.5-.5V8.9c0-.3.2-.5.5-.5s.5.2.5.5v4.2Zm4.8 0c0 .2-.1.4-.3.5h-.2c-.2 0-.3-.1-.4-.2l-2.1-2.8v2.5c0 .3-.2.5-.5.5s-.5-.2-.5-.5V8.9c0-.2.1-.4.3-.5h.2c.2 0 .3.1.4.2l2.1 2.8V8.9c0-.3.2-.5.5-.5s.5.2.5.5v4.2Zm3.4-2.6c.3 0 .5.2.5.5s-.2.5-.5.5h-1.5v1h1.5c.3 0 .5.2.5.5s-.2.5-.5.5h-2c-.3 0-.5-.2-.5-.5V8.9c0-.3.2-.5.5-.5h2c.3 0 .5.2.5.5s-.2.5-.5.5h-1.5v1h1.5Z"/></svg>'
        . '<span>' . e(t($label)) . '</span></a>';
}

/** Every share button that is switched on, for one public event page. */
function share_buttons(string $url, string $title, string $class = 'btn-sm'): string
{
    $out = line_share_button($url, 'Share on LINE', $class);
    if (share_more_on()) {
        $text = $title . ' ' . $url;
        $links = [
            ['WhatsApp', 'https://wa.me/?text=' . rawurlencode($text), 'send'],
            ['Facebook', 'https://www.facebook.com/sharer/sharer.php?u=' . rawurlencode($url), 'external'],
            ['X', 'https://x.com/intent/post?text=' . rawurlencode($title) . '&url=' . rawurlencode($url), 'external'],
        ];
        foreach ($links as [$name, $href, $ic]) {
            $out .= '<a class="btn ' . e($class) . ' btn-share" href="' . e($href) . '" target="_blank" rel="noopener noreferrer">' . icon($ic) . '<span>' . e($name) . '</span></a>';
        }
        $out .= '<a class="btn ' . e($class) . ' btn-share" href="' . e('mailto:?subject=' . rawurlencode($title) . '&body=' . rawurlencode($text)) . '">' . icon('mail') . '<span>' . e(t('Email')) . '</span></a>';
        $out .= '<button class="btn ' . e($class) . ' btn-share" type="button" data-copy="' . e($url) . '">' . icon('link') . '<span>' . e(t('Copy link')) . '</span></button>';
    }
    return $out;
}

/* The switches, in Settings, Site text and messages, under the social links. */
add_action('gatecraft_slot_settings_footer', function (array $ctx): void {
    $opts = fn(string $auto) => ['auto' => $auto, '1' => 'Shown', '0' => 'Hidden'];
    echo wp_kses(field('select', 'share_line', '"Share on LINE" button', (string)(setting('share_line') ?: 'auto'), ['options' => $opts('Automatic: shown when the site sells in yen'),
        'help' => 'On public event pages and booking pages. A plain link to LINE: no LINE script is loaded.']), allowed_html());
    echo wp_kses(field('select', 'share_more', 'WhatsApp, Facebook, X, email and copy link buttons', (string)(setting('share_more') ?: 'auto'), ['options' => $opts('Automatic: shown when the site sells in another currency than yen'),
        'help' => 'Plain links: nothing is loaded from those sites and nothing is shared until a visitor taps a button.']), allowed_html());
});
