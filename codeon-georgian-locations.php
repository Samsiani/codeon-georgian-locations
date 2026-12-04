<?php
/**
 * Plugin Name:       CodeOn Georgian Locations
 * Plugin URI:        https://wordpress.org/plugins/codeon-georgian-locations/
 * Description:       Georgian addresses at WooCommerce checkout — a Region → Municipality → Settlement picker with all 4,394 settlements of Georgia, in place of the free-text City field. Free. Also adds the CodeOn menu that the CodeOn plugins share.
 * Version:           0.5.0
 * Requires at least: 6.2
 * Requires PHP:      8.1
 * Requires Plugins:  woocommerce
 * Author:            CodeOn
 * Author URI:        https://codeon.ge
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       codeon-georgian-locations
 * Domain Path:       /languages
 *
 * @package CodeOn\Core
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

// Re-entry guard. Without it, an unfortunate combination (Jetpack
// Autoloader's plugin discovery, manual require_once from another
// plugin) can cause this file to be required more than once per
// request — re-running define() on already-defined constants would
// emit notices and re-running add_action would register duplicate
// hooks. Bail on the second include.
//
// The same guard pauses this copy while the plugin's old folder
// (`codeon-core`, from before the WordPress.org listing) is still active:
// WordPress loads that one first, so tell the admin to remove it.
if (defined('CODEON_CORE_VERSION')) {
    if (defined('CODEON_CORE_FILE') && CODEON_CORE_FILE !== __FILE__) {
        add_action('admin_notices', static function (): void {
            if (!current_user_can('activate_plugins')) {
                return;
            }
            printf(
                '<div class="notice notice-warning"><p>%s <a href="%s">%s</a></p></div>',
                esc_html__('An older copy of CodeOn Georgian Locations is still active, so this copy is paused. Deactivate and delete the old copy; your settings stay.', 'codeon-georgian-locations'),
                esc_url(admin_url('plugins.php')),
                esc_html__('Go to Plugins', 'codeon-georgian-locations')
            );
        });
    }
    return;
}

define('CODEON_CORE_VERSION', '0.5.0');
define('CODEON_CORE_FILE', __FILE__);
define('CODEON_CORE_PATH', plugin_dir_path(__FILE__));
define('CODEON_CORE_URL', plugin_dir_url(__FILE__));
define('CODEON_CORE_BASENAME', plugin_basename(__FILE__));
define('CODEON_CORE_SLUG', dirname(CODEON_CORE_BASENAME));     // dynamic — works even if folder is renamed
define('CODEON_CORE_MIN_PHP', '8.1');
define('CODEON_CORE_MIN_WP', '6.2');
define('CODEON_CORE_MIN_WC', '8.3');

// Per-plugin BUILD_ID. Core ships from .org as plain GPL source so the
// constant stays a static literal instead of a watermark scatter site.
define('CODEON_CORE_BUILD_ID', CODEON_CORE_VERSION);

// Composer autoloader via Jetpack Autoloader — required so co-installed
// CodeOn plugins (which each vendor codeon/framework) all share the
// HIGHEST framework version present at runtime, instead of the
// alphabetically-first plugin's version winning the registration race.
if (is_file(CODEON_CORE_PATH . 'vendor/autoload_packages.php')) {
    require_once CODEON_CORE_PATH . 'vendor/autoload_packages.php';
} elseif (is_file(CODEON_CORE_PATH . 'vendor/autoload.php')) {
    require_once CODEON_CORE_PATH . 'vendor/autoload.php';
} else {
    spl_autoload_register(static function (string $class): void {
        $prefix = 'CodeOn\\Core\\';
        if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
            return;
        }
        $relative = substr($class, strlen($prefix));
        $path = CODEON_CORE_PATH . 'includes/' . str_replace('\\', DIRECTORY_SEPARATOR, $relative) . '.php';
        if (is_file($path)) {
            require_once $path;
        }
    });
}

register_activation_hook(__FILE__, [\CodeOn\Core\Activator::class, 'activate']);

// HPOS compatibility — declared as early as possible.
add_action('before_woocommerce_init', static function (): void {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('cart_checkout_blocks', __FILE__, true);
    }
});

// Hub claim must run early — before paid plugins call Bootstrap::register.
// Priority 5 is fine here because the only thing that needs to happen
// EARLY is the hub claim filter; WC-dependent registration moves to the
// `init` hook inside Plugin::boot() so it runs AFTER WC has fired
// `woocommerce_loaded` (which WC fires at plugins_loaded(0), before
// our priority 5 — so binding to woocommerce_loaded here would miss it).
add_action('plugins_loaded', static function (): void {
    \CodeOn\Core\Plugin::instance()->boot();
}, 5);

// Friendly notice when WooCommerce is missing.
add_action('admin_notices', static function (): void {
    if (class_exists('WooCommerce') || !current_user_can('activate_plugins')) {
        return;
    }
    echo '<div class="notice notice-warning"><p>';
    echo esc_html(sprintf(
        /* translators: %s: WooCommerce */
        __('CodeOn Georgian Locations needs %s to be active for the address picker. The CodeOn menu still works without it.', 'codeon-georgian-locations'),
        'WooCommerce'
    ));
    echo '</p></div>';
});
