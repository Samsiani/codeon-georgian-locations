<?php
/**
 * Admin CSS/JS for the CodeOn dashboard and the Locations settings tabs.
 *
 * Enqueued from assets/ rather than printed inline, as the WordPress.org
 * plugin guidelines ask.
 *
 * @package CodeOn\Core
 */

declare(strict_types=1);

namespace CodeOn\Core;

use CodeOn\Framework\Admin\Assets;

defined('ABSPATH') || exit;

final class AdminAssets
{
    public static function register(): void
    {
        add_action('admin_enqueue_scripts', [self::class, 'enqueueDashboard']);
        // Fires only on this plugin's own settings page (any tab).
        add_action(Assets::enqueueAction(), [self::class, 'enqueueSettings'], 10, 2);
    }

    /** The CodeOn dashboard is the top-level `codeon` menu page. */
    public static function enqueueDashboard(string $hookSuffix): void
    {
        if ($hookSuffix !== 'toplevel_page_codeon') {
            return;
        }
        wp_enqueue_style(
            'codeon-core-dashboard',
            CODEON_CORE_URL . 'assets/css/admin-dashboard.css',
            [],
            CODEON_CORE_VERSION
        );
    }

    /**
     * Settings page assets: the Tbilisi tab (row reveal + settlements
     * picker) and the Diagnostics tab (test cascade). Both scripts do
     * nothing on tabs without their elements, so they load on every tab.
     */
    public static function enqueueSettings(string $hookSuffix, object $manifest): void
    {
        if (($manifest->slug ?? '') !== 'codeon-core') {
            return;
        }

        wp_enqueue_style(
            'codeon-core-tbilisi',
            CODEON_CORE_URL . 'assets/css/admin-tbilisi.css',
            [],
            CODEON_CORE_VERSION
        );
        // The picker runs on WooCommerce's selectWoo (a select2 fork)
        // and WooCommerce's select2 stylesheet.
        if (function_exists('WC')) {
            wp_enqueue_style(
                'codeon-core-select2',
                WC()->plugin_url() . '/assets/css/select2.css',
                [],
                defined('WC_VERSION') ? WC_VERSION : CODEON_CORE_VERSION
            );
        }
        wp_enqueue_script(
            'codeon-core-tbilisi',
            CODEON_CORE_URL . 'assets/js/admin-tbilisi.js',
            ['jquery', 'selectWoo'],
            CODEON_CORE_VERSION,
            true
        );
        wp_localize_script('codeon-core-tbilisi', 'CodeOnTbilisiAdmin', [
            'placeholder' => __('Type to search settlements…', 'codeon-georgian-locations'),
        ]);

        wp_enqueue_script(
            'codeon-core-diagnostics',
            CODEON_CORE_URL . 'assets/js/admin-diagnostics.js',
            [],
            CODEON_CORE_VERSION,
            true
        );
        wp_localize_script('codeon-core-diagnostics', 'CodeOnDiag', [
            'restBase' => rest_url('codeon-geo/v1/'),
            'labels'   => [
                'mun' => __('— municipality —', 'codeon-georgian-locations'),
                'set' => __('— settlement —', 'codeon-georgian-locations'),
            ],
        ]);
    }
}
