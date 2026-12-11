<?php
/**
 * Plugin Name:       Gatecraft
 * Description:       Sell tickets for your own events: priced categories, card and offline payments, QR tickets by email, and a phone camera door scanner.
 * Version:           2026.7.2.0
 * Requires at least: 6.7
 * Requires PHP:      8.1
 * Author:            Gatecraft
 * License:           GPL-2.0-or-later
 * Text Domain:       gatecraft
 */

declare(strict_types=1);

namespace Gatecraft;

if (!defined('ABSPATH')) exit;

// Another copy of Gatecraft is already running.
if (defined('GATECRAFT_VERSION')) {
    add_action('admin_notices', function () {
        if (!current_user_can('activate_plugins')) return;
        echo '<div class="notice notice-warning"><p>' . esc_html('Gatecraft is already loaded from another plugin folder, so this copy is switched off. Deactivate one of the two.') . '</p></div>';
    });
    return;
}

define('GATECRAFT_VERSION', '2026.7.2.0');
define('GATECRAFT_DB_VERSION', 27);
/** Connection version for other plugins: the functions in includes/api.php and the hooks in includes/extend.php. */
define('GATECRAFT_API', 1);
define('GATECRAFT_FILE', __FILE__);
define('GATECRAFT_DIR', plugin_dir_path(__FILE__));
define('GATECRAFT_URL', plugin_dir_url(__FILE__));

/** Missing PHP extensions stop activation with a clear message instead of a fatal error later. */
if (!function_exists(__NAMESPACE__ . '\\gatecraft_requirements')) {
function gatecraft_requirements(): array
{
    $missing = [];
    if (PHP_VERSION_ID < 80100) $missing[] = 'PHP 8.1 or newer (this server runs ' . PHP_VERSION . ')';
    // Sodium may come from the PHP extension or from the copy WordPress ships (sodium_compat); either works.
    if (!function_exists('sodium_crypto_secretbox')) $missing[] = 'PHP extension: sodium';
    foreach (['gd', 'mbstring', 'openssl'] as $ext) if (!extension_loaded($ext)) $missing[] = "PHP extension: $ext";
    return $missing;
}
}

if (gatecraft_requirements()) {
    add_action('admin_notices', function () {
        echo '<div class="notice notice-error"><p><strong>Gatecraft</strong> cannot run on this server. Missing: ' . esc_html(implode(', ', gatecraft_requirements())) . '</p></div>';
    });
    return;
}

spl_autoload_register(function (string $class) {
    $prefix = 'Gatecraft\\Lib\\chillerlan\\';
    if (!str_starts_with($class, $prefix)) return;
    $rel = substr($class, strlen($prefix));
    [$pkg, $rest] = array_pad(explode('\\', $rel, 2), 2, '');
    $dir = $pkg === 'QRCode' ? 'php-qrcode' : ($pkg === 'Settings' ? 'php-settings-container' : null);
    if (!$dir) return;
    $file = GATECRAFT_DIR . 'lib/chillerlan/' . $dir . '/src/' . str_replace('\\', '/', $rest) . '.php';
    if (is_file($file)) require $file;
});

foreach (['helpers', 'security', 'settings', 'auth', 'customer', 'view', 'mailer', 'notify', 'inventory', 'discounts',
          'orders', 'tax', 'i18n', 'audience', 'adminui', 'eventnav', 'manual', 'eventclone', 'infopages', 'brand', 'card-payments', 'qr', 'paypal', 'razorpay', 'export', 'reports', 'upload', 'eventpack', 'richtext', 'design', 'ticketcard', 'install', 'wp', 'guard', 'connect', 'migrate', 'extend', 'api', 'elementor', 'sharelinks'] as $gatecraft_file) {
    require_once GATECRAFT_DIR . 'includes/' . $gatecraft_file . '.php';
}
// Repeating events, high-demand protection and the Security check came over from Gatecraft Pro in 2026.3.0.0. An older
// Gatecraft Pro still brings its own copies of them (at plugins_loaded, priority 20), so Gatecraft loads its own just
// before, and only when no older Pro is installed; until Pro is updated, Pro's copies keep working.
add_action('plugins_loaded', function () {
    if (defined('GATECRAFT_PRO_VERSION') && version_compare(GATECRAFT_PRO_VERSION, '2026.3.0.0', '<')) {
        add_action('admin_notices', function () {
            if (!current_user_can('activate_plugins')) return;
            echo '<div class="notice notice-warning"><p>' . esc_html('Please update Gatecraft Pro to 2026.3.0.0 or later. Repeating events, high-demand protection and the Security check are now part of Gatecraft, and an older Gatecraft Pro still runs its own copies of them until it is updated.') . '</p></div>';
        });
        return;
    }
    foreach (['series', 'botcheck', 'security-check'] as $gatecraft_late) require_once GATECRAFT_DIR . 'includes/' . $gatecraft_late . '.php';
}, 5);
require_once GATECRAFT_DIR . 'includes/http/public.php';
require_once GATECRAFT_DIR . 'includes/http/admin.php';

register_activation_hook(__FILE__, __NAMESPACE__ . '\\gatecraft_activate');
register_deactivation_hook(__FILE__, __NAMESPACE__ . '\\gatecraft_deactivate');
