<?php
/**
 * Diagnostics tab — read-only dataset health.
 *
 * Shows the bundle's build timestamp + counts so a merchant can verify
 * the locations data is loaded correctly. Includes a small "test
 * cascade" widget where the merchant can simulate Region → Municipality
 * → Settlement selection to confirm the REST endpoints are responding.
 *
 * @package CodeOn\Core\Locations\Settings
 */

declare(strict_types=1);

namespace CodeOn\Core\Locations\Settings;

defined('ABSPATH') || exit;

use CodeOn\Core\Locations\Data\Repository;
use CodeOn\Framework\Admin\Tab;

final class DiagnosticsTab extends Tab
{
    public function slug(): string
    {
        return 'diagnostics';
    }

    public function label(): string
    {
        return __('Diagnostics', 'codeon-georgian-locations');
    }

    public function render(string $nonceAction): void
    {
        try {
            $repo = Repository::instance();
            $meta = $repo->meta();
        } catch (\RuntimeException $e) {
            echo '<div class="notice notice-error inline"><p>' .
                esc_html($e->getMessage()) . '</p></div>';
            return;
        }

        $sample = $repo->regions(includeOccupied: false);

        ?>
        <div class="codeon-diagnostics">
            <h2 class="screen-reader-text"><?php esc_html_e('Diagnostics', 'codeon-georgian-locations'); ?></h2>

            <table class="widefat striped" style="max-width:600px;">
                <tbody>
                    <tr>
                        <th><?php esc_html_e('Dataset version', 'codeon-georgian-locations'); ?></th>
                        <td><code><?php echo esc_html($meta['version']); ?></code></td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e('Built at', 'codeon-georgian-locations'); ?></th>
                        <td><?php echo esc_html($meta['built_at']); ?></td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e('Source', 'codeon-georgian-locations'); ?></th>
                        <td><code><?php
                            // Defensive: strip the legacy " via /…/scraper.py"
                            // suffix some older bundles carried — it leaked
                            // a local path in the admin UI.
                            $source = (string) ($meta['source'] ?? '');
                            $source = (string) preg_replace('/\s+via\s+\/.*$/u', '', $source);
                            echo esc_html($source);
                        ?></code></td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e('Regions', 'codeon-georgian-locations'); ?></th>
                        <td><?php echo esc_html(number_format_i18n($meta['region_count'])); ?></td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e('Municipalities', 'codeon-georgian-locations'); ?></th>
                        <td><?php echo esc_html(number_format_i18n($meta['municipality_count'])); ?></td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e('Settlements (cities + towns + villages)', 'codeon-georgian-locations'); ?></th>
                        <td><?php echo esc_html(number_format_i18n($meta['settlement_count'])); ?></td>
                    </tr>
                </tbody>
            </table>

            <h3 style="margin-top:24px;"><?php esc_html_e('Save-flow diagnostics', 'codeon-georgian-locations'); ?></h3>
            <p class="description"><?php esc_html_e('If you got "Security check failed" when saving the General tab, compare the nonce action below against what the form expects. Most often the cause is an aggressive page cache (LiteSpeed Cache, Cloudflare APO) caching the admin page HTML — exclude /wp-admin/ from caching to fix.', 'codeon-georgian-locations'); ?></p>
            <table class="widefat striped" style="max-width:600px;">
                <tbody>
                    <tr>
                        <th><?php esc_html_e('Expected nonce action', 'codeon-georgian-locations'); ?></th>
                        <td><code>codeon_admin_codeon-core</code></td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e('Required capability', 'codeon-georgian-locations'); ?></th>
                        <td><code>manage_woocommerce</code> — <?php
                            echo current_user_can('manage_woocommerce')
                                ? '<span style="color:#1d7e1d">✓ you have it</span>'
                                : '<span style="color:#d04a4a">✗ you do NOT have it</span>'; ?></td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e('Current user ID', 'codeon-georgian-locations'); ?></th>
                        <td><code><?php echo (int) get_current_user_id(); ?></code></td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e('Test nonce (now)', 'codeon-georgian-locations'); ?></th>
                        <td><code><?php echo esc_html(wp_create_nonce('codeon_admin_codeon-core')); ?></code></td>
                    </tr>
                </tbody>
            </table>

            <h3 style="margin-top:24px;"><?php esc_html_e('REST endpoints', 'codeon-georgian-locations'); ?></h3>
            <ul>
                <?php
                $base = rest_url('codeon-geo/v1/');
                foreach ([
                    'regions',
                    'regions/kakheti/municipalities',
                    'municipalities/telavi/settlements',
                    'search?q=კონდ&limit=5',
                ] as $path):
                    $url = $base . $path;
                    ?>
                    <li><a href="<?php echo esc_url($url); ?>" target="_blank" rel="noopener"><code><?php echo esc_html($url); ?></code></a></li>
                <?php endforeach; ?>
            </ul>

            <h3 style="margin-top:24px;"><?php esc_html_e('Test cascade', 'codeon-georgian-locations'); ?></h3>
            <p class="description"><?php esc_html_e('Pick a region to see its municipalities. Confirms the dataset is loaded and the REST endpoints are responding.', 'codeon-georgian-locations'); ?></p>

            <p>
                <select id="codeon-diag-region" style="min-width:240px;">
                    <option value=""><?php esc_html_e('— region —', 'codeon-georgian-locations'); ?></option>
                    <?php foreach ($sample as $r): ?>
                        <option value="<?php echo esc_attr($r['id']); ?>">
                            <?php echo esc_html($r['name_ka']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <select id="codeon-diag-mun" style="min-width:240px;" disabled>
                    <option value=""><?php esc_html_e('— municipality —', 'codeon-georgian-locations'); ?></option>
                </select>

                <select id="codeon-diag-set" style="min-width:240px;" disabled>
                    <option value=""><?php esc_html_e('— settlement —', 'codeon-georgian-locations'); ?></option>
                </select>
            </p>
        </div>

        <?php
    }
}
