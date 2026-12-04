<?php
/**
 * Plugin Name:       CodeOn Georgian Locations
 * Plugin URI:        https://wordpress.org/plugins/codeon-core/
 * Description:       Georgian addresses at WooCommerce checkout — a Region → Municipality → Settlement picker with all 4,394 settlements of Georgia, in place of the free-text City field. Free. Also adds the CodeOn menu that the CodeOn plugins share.
 * Version:           0.4.2
 * Requires at least: 6.2
 * Requires PHP:      8.1
 * Requires Plugins:  woocommerce
 * Author:            CodeOn (Samsiani)
 * Author URI:        https://codeon.ge
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       codeon-core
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
// hooks. Bail silently on the second include.
if (defined('CODEON_CORE_VERSION')) {
    return;
}

define('CODEON_CORE_VERSION', '0.4.2');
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

// Self-hosted updates from GitHub Releases (re-introduced in v0.2.7
// after dropping WordPress.org distribution). Polls
// github.com/Samsiani/codeon-georgian-locations for new tags every ~12h, surfaces
// matching `codeon-georgian-locations-vX.Y.Z.zip` release assets to WordPress's
// native Plugins → Updates UI. The release ZIP is built by this
// repo's release.yml on every `v*` tag push.
//
// The repo is public, so PUC hits the GitHub API
// unauthenticated — no PAT required in plugin code. Rate limit is
// per-IP (60 req/h unauthenticated), and PUC caches each poll for
// 12h, so even on a host that runs many WP sites the budget is fine.
if (is_file(CODEON_CORE_PATH . 'vendor/yahnis-elsts/plugin-update-checker/plugin-update-checker.php')) {
    require_once CODEON_CORE_PATH . 'vendor/yahnis-elsts/plugin-update-checker/plugin-update-checker.php';

    if (class_exists(\YahnisElsts\PluginUpdateChecker\v5\PucFactory::class)) {
        $codeonCoreUpdateChecker = \YahnisElsts\PluginUpdateChecker\v5\PucFactory::buildUpdateChecker(
            'https://github.com/Samsiani/codeon-georgian-locations/',
            __FILE__,
            'codeon-core'
        );
        // Pull from the `main` branch's tags. Combined with
        // enableReleaseAssets() below, PUC prefers the uploaded
        // codeon-georgian-locations-vX.Y.Z.zip asset over a tarball of the source
        // tree — important because the release ZIP is the only thing
        // that ships vendor/ inside the package.
        $codeonCoreUpdateChecker->setBranch('main');
        $vcsApi = $codeonCoreUpdateChecker->getVcsApi();
        if (method_exists($vcsApi, 'enableReleaseAssets')) {
            $vcsApi->enableReleaseAssets();
        }

        // Inject icon + banner URLs into the update payload. Without
        // these, WordPress shows the default-tile placeholder on
        // Dashboard → Updates and a blank header in the "View details"
        // modal — even though the artwork ships inside the plugin
        // ZIP. PUC doesn't auto-discover assets/icon/*; we have to
        // hand them to it via the puc_request_info_result-<slug>
        // filter. The filter fires once per upstream metadata fetch
        // and the result is cached in the external_updates-codeon-core
        // option for 12 h, so this isn't a per-request cost.
        add_filter(
            'puc_request_info_result-codeon-core',
            static function ($info) {
                if (!is_object($info)) {
                    return $info;
                }
                $base = plugins_url('assets/icon/', CODEON_CORE_FILE);
                $info->icons = [
                    '1x'      => $base . 'icon-128x128.png',
                    '2x'      => $base . 'icon-256x256.png',
                    'svg'     => $base . 'icon.svg',
                    'default' => $base . 'icon-256x256.png',
                ];
                $info->banners = [
                    'low'  => $base . 'banner-772x250.png',
                    'high' => $base . 'banner-1544x500.png',
                ];
                return $info;
            }
        );
    }
}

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

// 0.4.2 — the plugin moved to WordPress.org (folder codeon-georgian-locations).
// This GitHub copy (folder codeon-core) gets no further updates, so ask the
// admin to switch. "Switch now" installs nothing by itself: it deactivates
// this copy and activates the WordPress.org copy once that is installed.
const CODEON_CORE_WPORG_SLUG = 'codeon-georgian-locations';
const CODEON_CORE_WPORG_FILE = 'codeon-georgian-locations/codeon-georgian-locations.php';

add_action('admin_notices', static function (): void {
    if (!current_user_can('install_plugins') || !current_user_can('activate_plugins')) {
        return;
    }
    $installed = is_file(WP_PLUGIN_DIR . '/' . CODEON_CORE_WPORG_FILE);
    if ($installed) {
        $url   = wp_nonce_url(admin_url('admin-post.php?action=codeon_core_switch_to_wporg'), 'codeon_core_switch_to_wporg');
        $label = __('Switch now', 'codeon-core');
        $text  = __('CodeOn Georgian Locations now updates from WordPress.org, and the WordPress.org copy is installed. Switch to it: this deactivates this old copy and activates the new one. Your settings stay. Afterwards, delete the old copy from Plugins.', 'codeon-core');
    } else {
        $url   = wp_nonce_url(self_admin_url('update.php?action=install-plugin&plugin=' . CODEON_CORE_WPORG_SLUG), 'install-plugin_' . CODEON_CORE_WPORG_SLUG);
        $label = __('Install from WordPress.org', 'codeon-core');
        $text  = __('CodeOn Georgian Locations now updates from WordPress.org. This copy gets no more updates. Install the WordPress.org copy, then come back here and switch to it. Your settings stay.', 'codeon-core');
    }
    printf(
        '<div class="notice notice-warning"><p>%s</p><p><a class="button button-primary" href="%s">%s</a></p></div>',
        esc_html($text),
        esc_url($url),
        esc_html($label)
    );
});

add_action('admin_post_codeon_core_switch_to_wporg', static function (): void {
    if (!current_user_can('activate_plugins')) {
        wp_die(esc_html__('You do not have permission to do this.', 'codeon-core'));
    }
    check_admin_referer('codeon_core_switch_to_wporg');
    if (!is_file(WP_PLUGIN_DIR . '/' . CODEON_CORE_WPORG_FILE)) {
        wp_safe_redirect(admin_url('plugins.php'));
        exit;
    }
    deactivate_plugins(CODEON_CORE_BASENAME);
    $result = activate_plugin(CODEON_CORE_WPORG_FILE);
    if (is_wp_error($result)) {
        // Put this copy back so the site keeps working.
        activate_plugin(CODEON_CORE_BASENAME);
        wp_die(esc_html($result->get_error_message()), '', ['back_link' => true]);
    }
    wp_safe_redirect(admin_url('plugins.php?plugin_status=inactive'));
    exit;
});

// Friendly notice when WooCommerce is missing.
add_action('admin_notices', static function (): void {
    if (class_exists('WooCommerce') || !current_user_can('activate_plugins')) {
        return;
    }
    echo '<div class="notice notice-warning"><p>';
    echo esc_html(sprintf(
        /* translators: %s: WooCommerce */
        __('CodeOn Georgian Locations needs %s to be active for the address picker. The CodeOn menu still works without it.', 'codeon-core'),
        'WooCommerce'
    ));
    echo '</p></div>';
});
