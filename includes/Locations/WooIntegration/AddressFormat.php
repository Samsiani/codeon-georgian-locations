<?php
/**
 * Custom Georgian address format for emails, invoices, My Account.
 *
 * WC's default `GE` format is the country fallback — we replace it with
 * a Georgian-friendly layout that includes municipality on its own line.
 *
 * @package CodeOn\Core\Locations\WooIntegration
 */

declare(strict_types=1);

namespace CodeOn\Core\Locations\WooIntegration;

use CodeOn\Core\Locations\Data\Repository;

defined('ABSPATH') || exit;

final class AddressFormat
{
    public function register(): void
    {
        add_filter('woocommerce_localisation_address_formats', [$this, 'format']);
        add_filter('woocommerce_formatted_address_replacements', [$this, 'replacements'], 10, 2);
        add_filter('woocommerce_order_formatted_billing_address', [$this, 'mergeOrderBilling'], 10, 2);
        add_filter('woocommerce_order_formatted_shipping_address', [$this, 'mergeOrderShipping'], 10, 2);
    }

    /**
     * @param array<string,string> $formats
     * @return array<string,string>
     */
    public function format(array $formats): array
    {
        // Only placeholders WooCommerce knows: the block checkout copies
        // this format into the page and fills those alone, so a key of our
        // own showed raw in its address card ("{municipality_label}").
        // {name}
        // {company} (optional)
        // {address_1}
        // {address_2}
        // {city}                 ← settlement, municipality on its own line (replacements())
        // {state}, {postcode}    ← region + postcode
        // {country}
        $formats['GE'] = "{name}\n{company}\n{address_1}\n{address_2}\n{city}\n{state}, {postcode}\n{country}";
        return $formats;
    }

    /**
     * @param array<string,string> $replacements
     * @param array<string,mixed> $args
     * @return array<string,string>
     */
    public function replacements(array $replacements, array $args): array
    {
        $munLabel = isset($args['municipality_label']) ? (string) $args['municipality_label'] : '';

        // Tbilisi is a settlement, a municipality and a region at once;
        // Batumi, Kutaisi, Rustavi and Poti are their own municipality.
        // Print each name once: "თბილისი (Tbilisi)", not
        // "თბილისი, თბილისი, თბილისი (Tbilisi)".
        if (($args['country'] ?? '') === 'GE') {
            $city        = self::normalize((string) ($args['city'] ?? ''));
            $municipality = self::normalize($munLabel);
            $region      = Repository::instance()->regionByWcCode((string) ($args['state'] ?? ''));
            $regionNames = $region === null
                ? []
                : [self::normalize((string) $region['name_ka']), self::normalize((string) $region['name_en'])];

            if ($municipality !== '' && ($municipality === $city || in_array($municipality, $regionNames, true))) {
                $munLabel = '';
            }
            if ($city !== '' && in_array($city, $regionNames, true)) {
                $replacements['{city}']       = '';
                $replacements['{city_upper}'] = '';
            }

            // The municipality's own line, right after the settlement.
            if ($munLabel !== '') {
                $settlement             = (string) ($replacements['{city}'] ?? '');
                $replacements['{city}'] = $settlement === '' ? $munLabel : $settlement . "\n" . $munLabel;
            }
        }

        // No longer in any format of ours (see format()); a format that
        // still names it prints nothing raw.
        $replacements['{municipality_label}'] = '';
        return $replacements;
    }

    private static function normalize(string $name): string
    {
        return mb_strtolower(trim($name));
    }

    /**
     * @param array<string,mixed> $address
     * @return array<string,mixed>
     */
    public function mergeOrderBilling(array $address, \WC_Order $order): array
    {
        $address['municipality_label'] = (string) $order->get_meta('_billing_geo_municipality_label');
        return $address;
    }

    /**
     * @param array<string,mixed> $address
     * @return array<string,mixed>
     */
    public function mergeOrderShipping(array $address, \WC_Order $order): array
    {
        $address['municipality_label'] = (string) $order->get_meta('_shipping_geo_municipality_label');
        return $address;
    }
}
