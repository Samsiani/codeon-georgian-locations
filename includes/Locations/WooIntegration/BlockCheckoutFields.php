<?php
/**
 * Block-checkout (Cart/Checkout block) integration for Georgian addresses.
 *
 * Block checkout uses an entirely different field surface than the classic
 * shortcode checkout — woocommerce_default_address_fields and friends do
 * NOT apply here. Instead WC 8.6+ exposes
 * {@see woocommerce_register_additional_checkout_field()} for plugins to
 * register their own fields that render in both the block checkout AND the
 * block-based My Account address forms.
 *
 * Strategy:
 *   - Register `codeon/municipality` (select). The country locale places
 *     it right after Region (state), and the JS hides the options whose
 *     region doesn't match the chosen Region.
 *   - Settlement is WooCommerce's own City field (labelled "Settlement" by
 *     the GE locale), placed right after Municipality. A `<datalist>` of
 *     settlements, narrowed by JS to the chosen municipality, gives the
 *     customer suggestions while they type. Up to 0.5.0 the block also had
 *     a second settlement field (`codeon/settlement`) next to City; the
 *     core field can't be hidden on the block alone, because the classic
 *     checkout reads the same country locale.
 *
 * Server side: when the order is created, we read the municipality and
 * the city, write our standard `_billing_geo_*` meta, set the state to
 * the municipality's region, and store the settlement's canonical
 * Georgian name in the core `_billing_city`, as the classic checkout does.
 *
 * @package CodeOn\Core\Locations\WooIntegration
 */

declare(strict_types=1);

namespace CodeOn\Core\Locations\WooIntegration;

defined('ABSPATH') || exit;

use CodeOn\Core\Locations\Data\DisplayFormatter;
use CodeOn\Core\Locations\Data\Repository;
use CodeOn\Core\Locations\Data\Transliterator;
use CodeOn\Core\Locations\Settings\FieldMode;
use CodeOn\Core\Locations\Settings\TbilisiMode;

final class BlockCheckoutFields
{
    public const FIELD_MUN = 'codeon/municipality';

    public function register(): void
    {
        // WC bundles Blocks since 8.x. By the time Locations\Boot::register
        // runs (at our init hook), woocommerce_register_additional_checkout_field
        // is already defined. If the hook already fired we just call directly;
        // otherwise we hook in case Locations\Boot ran early for some reason.
        if (function_exists('woocommerce_register_additional_checkout_field')) {
            $this->registerFields();
        } else {
            add_action('woocommerce_blocks_loaded', [$this, 'registerFields']);
        }

        // Persist on order create — write our standard geo_* meta + sync
        // to the core `_billing_city` so WC reports keep working. Runs
        // before the Store API validates the order's address.
        add_action('woocommerce_store_api_checkout_update_order_from_request',
            [$this, 'syncToOrderMeta'], 10, 2);

        // Block field order: Region → Municipality → Settlement → Address.
        // After ClassicCheckoutFields::extendGeorgiaLocale (priority 10).
        add_filter('woocommerce_get_country_locale', [$this, 'orderBlockFields'], 20);

        // Inject the <datalist> into the checkout page footer.
        add_action('wp_footer', [$this, 'renderDatalist']);

        // Enqueue cascade JS on pages that contain the checkout/cart blocks.
        add_action('wp_enqueue_scripts', [$this, 'enqueueAssets']);
    }

    public function registerFields(): void
    {
        if (!function_exists('woocommerce_register_additional_checkout_field')) {
            // WC Blocks < 8.6 — additional checkout field API not available.
            return;
        }

        // Tbilisi mode replaces the cascade with either nothing (Mode A)
        // or a single Area select rendered through the vanilla WC city
        // field. Either way, no custom block-checkout fields needed.
        if (TbilisiMode::isActive()) {
            return;
        }

        $munMode = FieldMode::resolve(FieldMode::FIELD_MUNICIPALITY);

        // If Municipality is Disabled, fall back entirely to vanilla WC
        // address (no custom muni field — the WC `city` field handles
        // settlement input as plain text).
        if ($munMode === FieldMode::DISABLED) {
            return;
        }

        $repo = Repository::instance();
        $fmt  = DisplayFormatter::fromOptions();
        $opts = (array) get_option('codeon_core_settings', []);
        $showOccupied = (bool) ($opts['show_occupied'] ?? false);

        // Build the municipality options as a flat list, grouped by region
        // in dataset order. Plain municipality names, as on the classic
        // checkout: JS hides the options whose region doesn't match the
        // chosen Region.
        $munOptions = [];
        foreach ($repo->regions(includeOccupied: $showOccupied) as $region) {
            foreach ($region['municipalities'] as $m) {
                if (!$showOccupied && $m['occupied']) continue;
                $munOptions[$m['id']] = $fmt->label($m);
            }
        }

        woocommerce_register_additional_checkout_field([
            'id'         => self::FIELD_MUN,
            'label'      => __('Municipality', 'codeon-georgian-locations'),
            'location'   => 'address',
            'type'       => 'select',
            'required'   => $munMode === FieldMode::REQUIRED,
            'options'    => array_map(
                static fn(string $id, string $label) => ['value' => $id, 'label' => $label],
                array_keys($munOptions),
                array_values($munOptions)
            ),
            'attributes' => [
                'autocomplete'   => 'address-level3',
                'data-codeon-geo'=> 'municipality',
            ],
            'validate_callback' => [$this, 'validateMunicipality'],
            'sanitize_callback' => static fn(string $v): string => sanitize_key($v),
        ]);
    }

    public function validateMunicipality(mixed $value): \WP_Error|null
    {
        $value = is_string($value) ? $value : '';
        if ($value === '') return null; // optionality handled by `required`
        if (Repository::instance()->municipality($value) === null) {
            return new \WP_Error('codeon_invalid_municipality',
                __('Please pick a valid Georgian municipality.', 'codeon-georgian-locations'));
        }
        return null;
    }

    /**
     * Store the block checkout's location choices on the order.
     *
     * Runs on `woocommerce_store_api_checkout_update_order_from_request`,
     * after WooCommerce has copied the additional fields onto the order
     * and before it validates the address, so the state set here is the
     * one that gets validated.
     *
     * @param \WC_Order $order
     */
    public function syncToOrderMeta($order, ?\WP_REST_Request $request = null): void
    {
        if (!$order instanceof \WC_Order) return;

        $repo = Repository::instance();

        foreach (['billing', 'shipping'] as $ctx) {
            if ($order->{"get_{$ctx}_country"}() !== 'GE') {
                continue;
            }

            // WooCommerce stores additional address fields as
            // `_wc_billing/<field id>` / `_wc_shipping/<field id>`.
            $munId = (string) $order->get_meta('_wc_' . $ctx . '/' . self::FIELD_MUN);
            $mun   = $munId !== '' ? $repo->municipality($munId) : null;

            if ($mun === null) {
                // A retried checkout reuses the draft order: drop data
                // left over from an earlier attempt.
                foreach (['region_id', 'municipality_id', 'municipality_label', 'settlement_id', 'settlement_name'] as $key) {
                    $order->delete_meta_data("_{$ctx}_geo_{$key}");
                }
                continue;
            }

            // The state must be the municipality's region. JS keeps them
            // in step; without JS a hidden Region keeps the block's
            // pre-filled store state (e.g. TB), so fix it here.
            $region = $repo->region((string) $mun['region_id']);
            if ($region !== null && $order->{"get_{$ctx}_state"}() !== $region['wc_state_code']) {
                $order->{"set_{$ctx}_state"}($region['wc_state_code']);
            }

            $order->update_meta_data("_{$ctx}_geo_region_id",          $mun['region_id']);
            $order->update_meta_data("_{$ctx}_geo_municipality_id",    $mun['id']);
            $order->update_meta_data("_{$ctx}_geo_municipality_label", $mun['name_ka']);

            // Settlement is the core City field. When it names one of the
            // municipality's settlements, store its id and its canonical
            // Georgian name, as the classic checkout does. Anything else
            // stays as the customer typed it.
            $settlement = self::matchSettlement($mun, (string) $order->{"get_{$ctx}_city"}());
            if ($settlement !== null) {
                $order->update_meta_data("_{$ctx}_geo_settlement_id",   (int) $settlement['id']);
                $order->update_meta_data("_{$ctx}_geo_settlement_name", $settlement['name_ka']);
                $order->{"set_{$ctx}_city"}($settlement['name_ka']);
            } else {
                $order->delete_meta_data("_{$ctx}_geo_settlement_id");
                $order->delete_meta_data("_{$ctx}_geo_settlement_name");
            }
        }
        $order->save();
    }

    /**
     * Find the settlement of $mun that $typed names: its Georgian name or
     * its Latin transliteration, with or without the "(… municipality)"
     * suffix some names carry. Case-insensitive.
     *
     * @param array<string,mixed> $mun
     * @return array<string,mixed>|null
     */
    private static function matchSettlement(array $mun, string $typed): ?array
    {
        $needle = mb_strtolower(trim($typed));
        if ($needle === '') {
            return null;
        }
        foreach ($mun['settlements'] as $s) {
            $ka   = (string) $s['name_ka'];
            $base = trim((string) preg_replace('/\s*\(.*\)$/u', '', $ka));
            foreach ([$ka, $base] as $name) {
                $candidates = [
                    $name,
                    Transliterator::toLatin($name, true),
                    Transliterator::toLatin($name, false),
                    Transliterator::bilingual($name, true),
                    Transliterator::bilingual($name, false),
                ];
                foreach ($candidates as $candidate) {
                    if (mb_strtolower($candidate) === $needle) {
                        return $s;
                    }
                }
            }
        }
        return null;
    }

    /**
     * Place the block checkout's location fields in cascade order:
     * Region → Municipality → Settlement → Address. The Checkout block
     * orders fields by the country locale's `priority`.
     *
     * Core fields get the priorities they already have on the classic
     * checkout (WooCommerce's default address fields, which
     * ClassicCheckoutFields sets to Region 45 / Settlement 47), so the
     * classic form keeps its order. The classic checkout ignores the
     * `codeon/municipality` entry.
     *
     * @param array<string, array<string,mixed>> $locales
     * @return array<string, array<string,mixed>>
     */
    public function orderBlockFields(array $locales): array
    {
        if (TbilisiMode::isActive() || FieldMode::isDisabled(FieldMode::FIELD_MUNICIPALITY)) {
            return $locales;
        }
        $defaults = WC()->countries->get_default_address_fields();
        $ge       = (array) ($locales['GE'] ?? []);

        foreach (['state', 'city', 'address_1', 'address_2'] as $key) {
            if (isset($defaults[$key]['priority']) && !isset($ge[$key]['priority'])) {
                $ge[$key]['priority'] = (int) $defaults[$key]['priority'];
            }
        }
        if (isset($ge['state']['priority'])) {
            $ge[self::FIELD_MUN]['priority'] = (int) $ge['state']['priority'] + 1;
        }

        $locales['GE'] = $ge;
        return $locales;
    }

    /**
     * Inject the master <datalist> of settlements once per page. The
     * cascade JS binds it to the block's City (Settlement) input and
     * narrows it to the municipality chosen in the same address form.
     *
     * Datalist is only useful on pages with a checkout / cart / address
     * form — gate to those pages to keep page weight off the rest of
     * the site.
     */
    public function renderDatalist(): void
    {
        if (!self::isCheckoutOrAddressPage()) return;
        // Tbilisi mode replaces the cascade — no datalist needed.
        if (TbilisiMode::isActive()) return;
        // No muni/settlement custom field → no datalist to inject.
        if (FieldMode::isDisabled(FieldMode::FIELD_MUNICIPALITY)) return;
        if (FieldMode::isDisabled(FieldMode::FIELD_SETTLEMENT)) return;

        $repo = Repository::instance();
        $fmt  = DisplayFormatter::fromOptions();
        $opts = (array) get_option('codeon_core_settings', []);
        $showOccupied = (bool) ($opts['show_occupied'] ?? false);

        echo '<datalist id="codeon-geo-settlements">';
        foreach ($repo->regions(includeOccupied: $showOccupied) as $region) {
            foreach ($region['municipalities'] as $m) {
                if (!$showOccupied && $m['occupied']) continue;
                foreach ($m['settlements'] as $s) {
                    // Georgian value (what the classic checkout stores);
                    // the label lets Latin typing find it ("Kondoli").
                    printf(
                        '<option value="%s" data-mun="%s" label="%s"></option>',
                        esc_attr($s['name_ka']),
                        esc_attr($m['id']),
                        esc_attr($fmt->label($s))
                    );
                }
            }
        }
        echo '</datalist>';
    }

    public function enqueueAssets(): void
    {
        if (!self::isCheckoutOrAddressPage()) return;

        wp_enqueue_style(
            'codeon-core-checkout',
            CODEON_CORE_URL . 'assets/css/checkout.css',
            [],
            CODEON_CORE_VERSION
        );

        // No cascade work to do when Municipality is disabled OR
        // when Tbilisi mode is replacing the cascade — skip the
        // script payload entirely.
        if (TbilisiMode::isActive() || FieldMode::isDisabled(FieldMode::FIELD_MUNICIPALITY)) {
            return;
        }

        wp_enqueue_script(
            'codeon-core-blocks-cascade',
            CODEON_CORE_URL . 'assets/js/blocks-cascade.js',
            ['wp-data'],
            CODEON_CORE_VERSION,
            true
        );
        wp_localize_script('codeon-core-blocks-cascade', 'CodeOnGeoBlocks', [
            'munToState'   => self::munToState(),
            // Filter municipalities by Region only when the customer can
            // see and pick a Region; when it's hidden, JS fills it in.
            'filterByRegion' => !FieldMode::isDisabled(FieldMode::FIELD_REGION),
        ]);
    }

    /**
     * [municipality id => WooCommerce state code] for the cascade JS.
     *
     * @return array<string,string>
     */
    private static function munToState(): array
    {
        $repo = Repository::instance();
        $opts = (array) get_option('codeon_core_settings', []);
        $showOccupied = (bool) ($opts['show_occupied'] ?? false);

        $out = [];
        foreach ($repo->regions(includeOccupied: $showOccupied) as $region) {
            foreach ($region['municipalities'] as $m) {
                if (!$showOccupied && $m['occupied']) continue;
                $out[$m['id']] = $region['wc_state_code'];
            }
        }
        return $out;
    }

    private static function isCheckoutOrAddressPage(): bool
    {
        if (!function_exists('is_checkout') || !function_exists('is_account_page')) {
            return false;
        }
        // Block checkout still satisfies is_checkout(); My Account
        // edit-address satisfies is_account_page().
        return is_checkout() || is_account_page() || is_cart();
    }
}
