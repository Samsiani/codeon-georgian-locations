<?php
/**
 * Renders the toplevel_page_codeon dashboard — the landing page when a
 * merchant clicks "CodeOn" in the WP sidebar.
 *
 * Sections (top to bottom):
 *   1. Welcome card — explains the ecosystem mission, three short paragraphs.
 *      No action buttons here — each section below carries its own CTA.
 *   2. Georgian Locations dataset — at-a-glance stats + "Configure Locations".
 *   3. The CodeOn ecosystem — every plugin in the family + "Browse Extensions".
 *   4. Installed CodeOn plugins — sibling submenus.
 *   5. Help & resources.
 *
 * @package CodeOn\Core
 */

declare(strict_types=1);

namespace CodeOn\Core\Hub;

defined('ABSPATH') || exit;

use CodeOn\Core\Locations\Data\Repository;
use CodeOn\Core\Locations\Settings\FieldMode;
use CodeOn\Core\Locations\Settings\TbilisiMode;
use CodeOn\Framework\Extensions\Catalog;
use CodeOn\Framework\Extensions\CatalogClient;
use CodeOn\Framework\Plugin\HubRegistry;

final class DashboardRenderer
{
    public static function render(): void
    {
        if (!current_user_can('read')) {
            wp_die(esc_html__('You do not have permission to access this page.', 'codeon-georgian-locations'));
        }

        $hubPlugins = HubRegistry::registered('codeon');
        $hasWc      = class_exists('WooCommerce');
        $repo       = $hasWc ? Repository::instance() : null;

        $installedSlugs = [];
        foreach ($hubPlugins as $row) {
            $installedSlugs[$row['manifest']->slug] = $row['manifest']->version;
        }

        $ecosystem = self::ecosystem($installedSlugs);

        // Cascade master switch status pill (Locations ON / OFF).
        // Tbilisi mode wins — when active, the pill describes the
        // restricted scope rather than the global on/off.
        $opts             = (array) get_option('codeon_core_settings', []);
        $locationsEnabled = (bool) ($opts['locations_enabled'] ?? true);
        $tbilisiActive    = TbilisiMode::isActive();
        if ($tbilisiActive) {
            $extras = TbilisiMode::scope() === TbilisiMode::SCOPE_PLUS
                ? count(TbilisiMode::surroundingSettlementIds())
                : 0;
            $pillClass = 'on';
            $pillIcon  = 'location';
            $pillText  = $extras > 0
                ? sprintf(
                    /* translators: %d: number of surrounding settlement areas */
                    _n('Locations: Tbilisi + %d area', 'Locations: Tbilisi + %d areas', $extras, 'codeon-georgian-locations'),
                    $extras
                )
                : __('Locations: Tbilisi only', 'codeon-georgian-locations');
        } else {
            $pillClass = $locationsEnabled ? 'on' : 'off';
            $pillIcon  = $locationsEnabled ? 'yes-alt' : 'marker';
            $pillText  = $locationsEnabled
                ? __('Locations cascade is ON', 'codeon-georgian-locations')
                : __('Locations cascade is OFF', 'codeon-georgian-locations');
        }

        ?>
        <div class="wrap codeon-wrap codeon-dashboard">
            <h1 class="screen-reader-text"><?php esc_html_e('CodeOn Dashboard', 'codeon-georgian-locations'); ?></h1>

            <div class="codeon-card codeon-welcome">
                <div class="codeon-welcome-head">
                    <h2><?php esc_html_e('Welcome to CodeOn', 'codeon-georgian-locations'); ?></h2>
                    <?php if ($hasWc): ?>
                        <span class="codeon-status-pill codeon-status-pill--<?php echo esc_attr($pillClass); ?>">
                            <span class="dashicons dashicons-<?php echo esc_attr($pillIcon); ?>" aria-hidden="true"></span>
                            <?php echo esc_html($pillText); ?>
                        </span>
                    <?php endif; ?>
                </div>
                <p class="codeon-welcome-lede">
                    <?php esc_html_e('CodeOn is a plugin family for Georgian WooCommerce stores. Every CodeOn plugin joins this one menu and looks the same, so once you know one, you know the rest.', 'codeon-georgian-locations'); ?>
                </p>
                <p>
                    <?php esc_html_e('CodeOn Georgian Locations (this plugin, free) adds Georgian addresses to WooCommerce checkout: customers pick their region, municipality and settlement from all 13 regions, 77 municipalities and 4,394 settlements, checked on the server. It also holds this CodeOn menu for the rest of the family.', 'codeon-georgian-locations'); ?>
                </p>
                <p>
                    <?php esc_html_e('The premium plugins sold at codeon.ge sit in this same menu: every major Georgian payment method (TBC, BOG, Flitt, Credo) with their card and installment variants, the Fina ↔ WooCommerce accounting sync, and QuickShipper courier delivery.', 'codeon-georgian-locations'); ?>
                </p>
                <p class="codeon-welcome-actions">
                    <a class="codeon-welcome-link" href="https://codeon.ge" target="_blank" rel="noopener">
                        <?php esc_html_e('Visit codeon.ge', 'codeon-georgian-locations'); ?>
                        <span class="dashicons dashicons-external" aria-hidden="true"></span>
                    </a>
                </p>
            </div>

            <?php if ($hasWc && $repo !== null): ?>
                <div class="codeon-card codeon-locations-card">
                    <div class="codeon-card-head">
                        <div>
                            <h3><?php esc_html_e('Georgian Locations dataset', 'codeon-georgian-locations'); ?></h3>
                            <p class="description codeon-card-sub">
                                <?php
                                $built = (string) ($repo->meta()['built_at'] ?? '');
                                echo esc_html(sprintf(
                                    /* translators: %s: ISO-8601 timestamp */
                                    __('Bundle built %s. Configure how the cascade appears at checkout below.', 'codeon-georgian-locations'),
                                    $built
                                ));
                                ?>
                            </p>
                        </div>
                        <a class="button button-primary codeon-card-cta" href="<?php echo esc_url(admin_url('admin.php?page=codeon-core&tab=general')); ?>">
                            <span class="dashicons dashicons-admin-settings" aria-hidden="true"></span>
                            <?php esc_html_e('Configure Locations', 'codeon-georgian-locations'); ?>
                        </a>
                    </div>
                    <?php $meta = $repo->meta(); ?>
                    <ul class="codeon-stats">
                        <?php if ($tbilisiActive): ?>
                            <li>
                                <strong><?php echo esc_html(__('Tbilisi', 'codeon-georgian-locations')); ?></strong>
                                <span><?php esc_html_e('coverage scope', 'codeon-georgian-locations'); ?></span>
                            </li>
                            <li>
                                <strong><?php echo esc_html(number_format_i18n(count(TbilisiMode::areaList()))); ?></strong>
                                <span><?php esc_html_e('areas at checkout', 'codeon-georgian-locations'); ?></span>
                            </li>
                            <li>
                                <strong>
                                    <?php
                                    echo esc_html(
                                        TbilisiMode::scope() === TbilisiMode::SCOPE_PLUS
                                            ? __('Tbilisi + surroundings', 'codeon-georgian-locations')
                                            : __('Tbilisi only', 'codeon-georgian-locations')
                                    );
                                    ?>
                                </strong>
                                <span><?php esc_html_e('mode', 'codeon-georgian-locations'); ?></span>
                            </li>
                        <?php else: ?>
                            <li>
                                <strong><?php echo esc_html(number_format_i18n($meta['region_count'])); ?></strong>
                                <span><?php esc_html_e('regions', 'codeon-georgian-locations'); ?></span>
                            </li>
                            <li>
                                <strong><?php echo esc_html(number_format_i18n($meta['municipality_count'])); ?></strong>
                                <span><?php esc_html_e('municipalities', 'codeon-georgian-locations'); ?></span>
                            </li>
                            <li>
                                <strong><?php echo esc_html(number_format_i18n($meta['settlement_count'])); ?></strong>
                                <span><?php esc_html_e('settlements', 'codeon-georgian-locations'); ?></span>
                            </li>
                            <li>
                                <strong><?php echo esc_html(self::fieldModeLabel(FieldMode::resolve(FieldMode::FIELD_REGION))); ?></strong>
                                <span><?php esc_html_e('Region field', 'codeon-georgian-locations'); ?></span>
                            </li>
                            <li>
                                <strong><?php echo esc_html(self::fieldModeLabel(FieldMode::resolve(FieldMode::FIELD_MUNICIPALITY))); ?></strong>
                                <span><?php esc_html_e('Municipality field', 'codeon-georgian-locations'); ?></span>
                            </li>
                            <li>
                                <strong><?php echo esc_html(self::fieldModeLabel(FieldMode::resolve(FieldMode::FIELD_SETTLEMENT))); ?></strong>
                                <span><?php esc_html_e('Settlement field', 'codeon-georgian-locations'); ?></span>
                            </li>
                        <?php endif; ?>
                    </ul>
                </div>
            <?php else: ?>
                <div class="notice notice-warning inline">
                    <p><?php esc_html_e('WooCommerce is not active — install and activate it to use the Georgian Locations cascade.', 'codeon-georgian-locations'); ?></p>
                </div>
            <?php endif; ?>

            <div class="codeon-card">
                <div class="codeon-card-head">
                    <div>
                        <h3><?php esc_html_e('The CodeOn ecosystem', 'codeon-georgian-locations'); ?></h3>
                        <p class="description codeon-card-sub">
                            <?php esc_html_e('Every plugin in the CodeOn family. Plugins you have installed are marked. The rest are available at codeon.ge.', 'codeon-georgian-locations'); ?>
                        </p>
                    </div>
                    <a class="button button-secondary codeon-card-cta" href="<?php echo esc_url(admin_url('admin.php?page=codeon-extensions')); ?>">
                        <span class="dashicons dashicons-screenoptions" aria-hidden="true"></span>
                        <?php esc_html_e('Browse Extensions', 'codeon-georgian-locations'); ?>
                    </a>
                </div>
                <div class="codeon-ecosystem-grid">
                    <?php foreach ($ecosystem as $plugin): ?>
                        <div class="codeon-ecosystem-item<?php echo $plugin['installed'] ? ' is-installed' : ''; ?>">
                            <div class="codeon-ecosystem-head">
                                <h4><?php echo esc_html($plugin['name']); ?></h4>
                                <?php if ($plugin['installed']): ?>
                                    <span class="codeon-ecosystem-badge codeon-ecosystem-badge--active">
                                        <span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
                                        <?php
                                        if ($plugin['version'] !== '') {
                                            /* translators: %s: plugin version e.g. v0.3.10 */
                                            echo esc_html(sprintf(__('Installed v%s', 'codeon-georgian-locations'), $plugin['version']));
                                        } else {
                                            esc_html_e('Installed', 'codeon-georgian-locations');
                                        }
                                        ?>
                                    </span>
                                <?php elseif ($plugin['free']): ?>
                                    <span class="codeon-ecosystem-badge codeon-ecosystem-badge--free">
                                        <?php esc_html_e('Free', 'codeon-georgian-locations'); ?>
                                    </span>
                                <?php else: ?>
                                    <span class="codeon-ecosystem-badge codeon-ecosystem-badge--available">
                                        <?php esc_html_e('Available', 'codeon-georgian-locations'); ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                            <?php if ($plugin['category'] !== ''): ?>
                                <div class="codeon-ecosystem-category"><?php echo esc_html($plugin['category']); ?></div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="codeon-card">
                <h3><?php esc_html_e('Installed CodeOn plugins', 'codeon-georgian-locations'); ?></h3>
                <?php if (empty($hubPlugins)): ?>
                    <p class="description"><?php esc_html_e('Only Core is installed. Browse Extensions to add payment plugins.', 'codeon-georgian-locations'); ?></p>
                <?php else: ?>
                    <ul class="codeon-plugin-list">
                        <?php foreach ($hubPlugins as $row):
                            $manifest = $row['manifest'];
                            ?>
                            <li>
                                <a href="<?php echo esc_url(admin_url('admin.php?page=' . $manifest->slug)); ?>">
                                    <?php echo esc_html($manifest->resolveHubLabel()); ?>
                                </a>
                                <?php if ($manifest->version !== ''): ?>
                                    <span class="codeon-version">v<?php echo esc_html($manifest->version); ?></span>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>

            <div class="codeon-card codeon-links">
                <h3><?php esc_html_e('Help &amp; resources', 'codeon-georgian-locations'); ?></h3>
                <ul>
                    <li><a href="https://wordpress.org/support/plugin/codeon-georgian-locations/" target="_blank" rel="noopener"><?php esc_html_e('Support forum', 'codeon-georgian-locations'); ?></a></li>
                    <li><a href="https://codeon.ge" target="_blank" rel="noopener">codeon.ge</a></li>
                </ul>
            </div>
        </div>
        <?php
    }

    /**
     * Build the merged ecosystem list — codeon-core + every plugin in
     * the live codeon.ge catalog, with a hardcoded fallback so the
     * section never renders empty (first install / network down).
     *
     * @param array<string,string> $installedSlugs slug => version map of currently registered hub plugins
     * @return list<array{name:string,tagline:string,category:string,url:string,admin_url:string,installed:bool,version:string,free:bool}>
     */
    private static function ecosystem(array $installedSlugs): array
    {
        $rows = [];

        // codeon-core itself (this plugin) — always first, always installed.
        $rows[] = [
            'slug'      => 'codeon-core',
            'name'      => __('CodeOn Georgian Locations', 'codeon-georgian-locations'),
            'tagline'   => __('Georgian addresses at WooCommerce checkout: region, municipality and settlement from all 4,394 settlements of Georgia. Also holds the CodeOn menu for the rest of the family.', 'codeon-georgian-locations'),
            'category'  => __('Free · Locations', 'codeon-georgian-locations'),
            'url'       => 'https://codeon.ge/plugins/shipping/georgian-locations',
            'admin_url' => admin_url('admin.php?page=codeon-core'),
            'installed' => true,
            'version'   => defined('CODEON_CORE_VERSION') ? (string) CODEON_CORE_VERSION : '',
            'free'      => true,
        ];

        // Pull live catalog from codeon.ge. CatalogClient::fetch() reads
        // the transient first, only HTTPs on miss, and returns null only
        // when both cache AND network fail.
        $catalog = (new CatalogClient())->fetch();

        if ($catalog instanceof Catalog && $catalog->plugins !== []) {
            foreach ($catalog->plugins as $plugin) {
                $installed = isset($installedSlugs[$plugin->pluginSlug]);
                $rows[] = [
                    'slug'      => $plugin->pluginSlug,
                    'name'      => $plugin->name,
                    'tagline'   => $plugin->tagline !== '' ? $plugin->tagline : $plugin->description,
                    'category'  => self::categoryLabel($catalog, $plugin->category),
                    'url'       => $plugin->productUrl,
                    'admin_url' => $installed ? admin_url('admin.php?page=' . $plugin->pluginSlug) : '',
                    'installed' => $installed,
                    'version'   => $installed ? ($installedSlugs[$plugin->pluginSlug] ?? '') : '',
                    'free'      => false,
                ];
            }
            return self::sortByFamily($rows);
        }

        // Offline / first-load fallback. Hand-curated to match the
        // ecosystem table in `codeon-plugin-basic-architecture/README.md`.
        // Slugs match each plugin's WordPress folder so the installed
        // detection still works against $installedSlugs.
        $fallback = [
            ['fina-sync',                    __('Fina ↔ WooCommerce Sync', 'codeon-georgian-locations'),  __('Sync', 'codeon-georgian-locations'),       __('Keep WooCommerce products, prices and stock aligned with the Fina accounting system on a scheduled sync.', 'codeon-georgian-locations'),                                              'https://codeon.ge/plugins/synchronization/fina'],
            ['quickshipper-delivery',        __('QuickShipper Delivery', 'codeon-georgian-locations'),    __('Shipping', 'codeon-georgian-locations'),   __('Real-time WooCommerce shipping rates from QuickShipper couriers (Glovo, Wolt, Go Delivery, OnWay, Easy Way, Georgian Post, …).', 'codeon-georgian-locations'),                'https://codeon.ge/plugins/shipping/quickshipper'],
            ['codeon-tbc-card-payment',      __('TBC Card Payments', 'codeon-georgian-locations'),        __('Payments', 'codeon-georgian-locations'),   __('TBC Bank Card (TPay) gateway — Visa / Mastercard / Apple Pay / Google Pay, 3DS, pre-auth + capture, refunds.', 'codeon-georgian-locations'),                                       'https://codeon.ge/plugins/payments/tbc-card'],
            ['codeon-tbc-installments',      __('TBC Online Installments', 'codeon-georgian-locations'),  __('Payments', 'codeon-georgian-locations'),   __('TBC Bank installments gateway for WooCommerce.', 'codeon-georgian-locations'),                                                                                                  'https://codeon.ge/plugins/payments/tbc-inst'],
            ['codeon-bog-card-payment',      __('BOG Card Payments', 'codeon-georgian-locations'),        __('Payments', 'codeon-georgian-locations'),   __('Bank of Georgia Card (iPay) gateway — Card / Apple Pay / Google Pay / BOG P2P / MR / Gift Card via Business API v1.', 'codeon-georgian-locations'),                              'https://codeon.ge/plugins/payments/bog-card'],
            ['codeon-bog-installments',      __('BOG Installments', 'codeon-georgian-locations'),         __('Payments', 'codeon-georgian-locations'),   __('Bank of Georgia monthly-installments gateway for WooCommerce, with checkout estimator and reconcile sweep.', 'codeon-georgian-locations'),                                      'https://codeon.ge/plugins/payments/bog-inst'],
            ['codeon-flitt-payment',         __('Flitt Payments', 'codeon-georgian-locations'),           __('Payments', 'codeon-georgian-locations'),   __('Flitt (ex-Fondy) hosted-redirect card gateway with synchronous refunds and signed webhooks.', 'codeon-georgian-locations'),                                                      'https://codeon.ge/plugins/payments/flitt'],
            ['codeon-credo-installments',    __('Credo Installments', 'codeon-georgian-locations'),       __('Payments', 'codeon-georgian-locations'),   __('Credo Bank installments gateway for WooCommerce (polling-only, no webhook).', 'codeon-georgian-locations'),                                                                     'https://codeon.ge/plugins/payments/credo-inst'],
        ];

        foreach ($fallback as [$slug, $name, $category, $tagline, $url]) {
            $installed = isset($installedSlugs[$slug]);
            $rows[] = [
                'slug'      => $slug,
                'name'      => $name,
                'tagline'   => $tagline,
                'category'  => $category,
                'url'       => $url,
                'admin_url' => $installed ? admin_url('admin.php?page=' . $slug) : '',
                'installed' => $installed,
                'version'   => $installed ? ($installedSlugs[$slug] ?? '') : '',
                'free'      => false,
            ];
        }

        return self::sortByFamily($rows);
    }

    /**
     * Sort the ecosystem rows so plugins from the same bank/family
     * sit side-by-side (BoG card ↔ BoG installments, TBC card ↔ TBC
     * installments). Unknown slugs fall to the end alphabetically.
     *
     * @param list<array<string,mixed>> $rows
     * @return list<array<string,mixed>>
     */
    private static function sortByFamily(array $rows): array
    {
        $priority = [
            'codeon-core'                 => 0,   // host plugin always first
            'codeon-bog-card-payment'     => 10,  // BoG family
            'codeon-bog-installments'     => 11,
            'codeon-tbc-card-payment'     => 20,  // TBC family
            'codeon-tbc-installments'     => 21,
            'codeon-flitt-payment'        => 30,
            'codeon-credo-installments'   => 40,
            'fina-sync'                   => 50,  // sync family
            'codeon-1c-sync'              => 51,
            'quickshipper-delivery'       => 60,  // shipping
        ];

        usort($rows, static function (array $a, array $b) use ($priority): int {
            $pa = $priority[$a['slug'] ?? ''] ?? 99;
            $pb = $priority[$b['slug'] ?? ''] ?? 99;
            if ($pa !== $pb) {
                return $pa <=> $pb;
            }
            return strcmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? ''));
        });

        return array_values($rows);
    }

    /** Resolve a category id to its human label via the catalog manifest. */
    private static function categoryLabel(Catalog $catalog, string $categoryId): string
    {
        if ($categoryId === '') {
            return '';
        }
        foreach ($catalog->categories as $category) {
            if ($category->id === $categoryId) {
                return $category->label;
            }
        }
        return $categoryId;
    }

    /** Short, dashboard-friendly label for a 3-state field mode. */
    private static function fieldModeLabel(string $mode): string
    {
        return match ($mode) {
            FieldMode::DISABLED => __('Disabled', 'codeon-georgian-locations'),
            FieldMode::OPTIONAL => __('Optional', 'codeon-georgian-locations'),
            FieldMode::REQUIRED => __('Required', 'codeon-georgian-locations'),
            default             => $mode,
        };
    }
}
