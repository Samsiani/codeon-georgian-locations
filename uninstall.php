<?php
/**
 * Fires when CodeOn Georgian Locations is fully uninstalled (not just deactivated).
 * Removes Core's own options. Order meta (_billing_geo_*, _shipping_geo_*)
 * is intentionally preserved — past orders should remain accurate even
 * after the plugin is gone.
 *
 * @package CodeOn\Core
 */

defined('WP_UNINSTALL_PLUGIN') || exit;

$codeon_core_options = [
    'codeon_core_settings',
    'codeon_core_dataset_version',
    'codeon_core_activated_at',
    'codeon_framework_catalog_consent',
];

foreach ($codeon_core_options as $codeon_core_option) {
    delete_option($codeon_core_option);
    delete_site_option($codeon_core_option);
}

// Drop our REST cache transients.
delete_transient('codeon_core_locations_etag');
delete_transient('codeon_framework_catalog_v2');
