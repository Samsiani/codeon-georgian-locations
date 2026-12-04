<?php
/**
 * Hub claim: makes CodeOn Georgian Locations (formerly CodeOn Core) the
 * canonical owner of toplevel_page_codeon.
 *
 * Uses one override point from the framework's docs/HUB_ARCHITECTURE.md §6:
 *   codeon/hub/toplevel_config — own the brand label/icon/dashboard.
 * CodeOn → Extensions is left to the framework (see register()).
 *
 * The framework's HubRegistry sees our dashboardCallback is callable and
 * removes its own duplicate "CodeOn → CodeOn" sub-entry automatically
 * (HubRegistry.php:273-278).
 *
 * @package CodeOn\Core
 */

declare(strict_types=1);

namespace CodeOn\Core\Hub;

defined('ABSPATH') || exit;

use CodeOn\Framework\Plugin\HubRegistry;

final class CoreHubBoot
{
    public static function register(): void
    {
        // 1) Top-level identity. The framework merges our return into its
        //    defaults via array_merge so any keys we omit fall through.
        add_filter(HubRegistry::FILTER_TOPLEVEL_CONFIG, [self::class, 'topLevelConfig'], 10, 2);

        // 2) CodeOn → Extensions is the framework's own page. With a paid
        //    CodeOn plugin active, that plugin's framework adds it (license
        //    unlock + install included); on its own this plugin's bundled
        //    framework adds a links-only version.

        // 3) Defensive: send aggressive no-cache headers on every codeon admin
        //    page render. Some WP hosts (CyberPanel/LSCache, Wordfence) ignore
        //    WP core's nocache_headers and serve stale HTML containing dead
        //    nonces, causing the framework's admin-post handler to wp_die with
        //    "Security check failed" on Save. WordPress core sends nocache
        //    headers but only on /wp-admin URLs that include `Cache-Control:
        //    no-cache`. Re-asserting `no-store` is a stronger hint that
        //    front-edge caches honour.
        add_action('admin_init', [self::class, 'sendNoCacheHeaders']);
    }

    /**
     * Force aggressive no-cache headers on every WP-Admin page where our
     * plugin's UI participates. Idempotent + cheap; runs only in admin.
     */
    public static function sendNoCacheHeaders(): void
    {
        if (headers_sent()) return;
        nocache_headers();
        // Stronger directive than nocache_headers() — `no-store` tells edge
        // caches (LiteSpeed/Cloudflare) not to retain the response at all,
        // which is what protects nonces from being recycled.
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0', true);
        header('Pragma: no-cache', true);
    }

    /**
     * @param array{label?:string,icon?:string,position?:int,capability?:string,dashboardCallback?:?callable} $defaults
     */
    public static function topLevelConfig(array $defaults, string $group): array
    {
        if ($group !== 'codeon') {
            return $defaults;
        }
        return [
            'label'             => __('CodeOn', 'codeon-georgian-locations'),
            // Inline data-URI keeps the icon shipping with the plugin
            // without a separate HTTP request. Falls back to dashicon if
            // the SVG file is missing for any reason.
            'icon'              => self::iconDataUri(),
            'position'          => 56,
            'capability'        => 'manage_woocommerce',
            'dashboardCallback' => [DashboardRenderer::class, 'render'],
        ];
    }

    private static function iconDataUri(): string
    {
        $iconPath = CODEON_CORE_PATH . 'assets/icon/menu-icon.svg';
        if (is_readable($iconPath)) {
            $svg = (string) file_get_contents($iconPath);
            return 'data:image/svg+xml;base64,' . base64_encode($svg);
        }
        return 'dashicons-superhero';
    }
}
