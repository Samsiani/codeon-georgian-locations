<?php
/**
 * Tbilisi & surroundings settings tab.
 *
 * Three controls:
 *   - master toggle (`tbilisi_only_mode`) — turns the override on
 *   - scope radio (`tbilisi_scope`) — Tbilisi only, OR Tbilisi + surroundings
 *   - surroundings picker (`tbilisi_surrounding_settlements`) — Select2-ajax
 *     over the 4,394-strong settlement dataset, results fetched via the
 *     existing `/wp-json/codeon-geo/v1/search` endpoint
 *
 * The picker is rendered via `Field::raw()` because the settlements list
 * is too large to inline as a static `<select>`. Currently-saved
 * settlements get pre-rendered as `<option selected>` so Select2's
 * initial value is hydrated server-side without a separate REST call.
 *
 * @package CodeOn\Core\Locations\Settings
 */

declare(strict_types=1);

namespace CodeOn\Core\Locations\Settings;

defined('ABSPATH') || exit;

use CodeOn\Core\Locations\Data\DisplayFormatter;
use CodeOn\Core\Locations\Data\Repository;
use CodeOn\Framework\Admin\Tab;
use CodeOn\Framework\Schema\Field;
use CodeOn\Framework\Storage\SettingsRepository;

final class TbilisiTab extends Tab
{
    public function __construct(private readonly SettingsRepository $repo) {}

    public function slug(): string
    {
        return 'tbilisi';
    }

    public function label(): string
    {
        return __('Tbilisi & surroundings', 'codeon-georgian-locations');
    }

    public function repository(): SettingsRepository
    {
        return $this->repo;
    }

    /**
     * Manually thread the surroundings multiselect through the save
     * pipeline. Framework's FieldValidator skips Field::RAW entries
     * (no built-in sanitizer / validator), so the picker's POST data
     * never reaches the repository. We pull the raw POST here,
     * sanitize to a list of positive integers (settlement IDs), and
     * inject it into the clean payload that the framework persists.
     *
     * @param array<string,mixed> $clean
     * @return array<string,mixed>
     */
    public function beforeSave(array $clean): array
    {
        // The framework's save handler has already checked these; check
        // again here so this read of $_POST stands on its own.
        if (
            !current_user_can('manage_woocommerce')
            || !isset($_POST['_wpnonce'])
            || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_wpnonce'])), 'codeon_admin_codeon-core')
        ) {
            return $clean;
        }
        $raw = isset($_POST['codeon']['tbilisi_surrounding_settlements'])
            ? array_map('absint', (array) wp_unslash($_POST['codeon']['tbilisi_surrounding_settlements']))
            : [];
        $repo = Repository::instance();
        $ids  = [];
        foreach ($raw as $candidate) {
            $sid = (int) $candidate;
            if ($sid <= 0) continue;
            if ($repo->settlement($sid) === null) continue;
            $ids[] = $sid;
        }
        $clean['tbilisi_surrounding_settlements'] = array_values(array_unique($ids));
        return $clean;
    }

    /**
     * Render strategy:
     *
     *   1) assets/css/admin-tbilisi.css (enqueued in <head>) keeps our
     *      conditional rows `display: none` from the very first paint —
     *      no visible→hidden flash.
     *
     *   2) Delegate to the framework schema renderer.
     *
     *   3) assets/js/admin-tbilisi.js (enqueued in the footer, so it runs
     *      before any DOMContentLoaded handler):
     *        - detaches our rows from the framework's broken automatic
     *          showWhen logic (removes `data-codeon-show*` so the
     *          framework JS skips them entirely)
     *        - runs our own reveal logic.
     *
     * Why bypass the framework's showWhen entirely:
     *   The framework renders every checkbox as a hidden `<input
     *   type="hidden" value="0">` next to the real checkbox sharing
     *   the same name (so unchecked boxes still POST 0). Its
     *   `inputValue()` helper reads `[name="codeon[…]"]` via plain
     *   `querySelector` and matches the hidden input first — so it
     *   always returns "0" regardless of checkbox state. Every
     *   checkbox-gated showWhen across every consumer plugin is
     *   silently broken. Patching the vendored framework JS in
     *   codeon-core doesn't help on stores that have other CodeOn
     *   plugins co-installed (WP only registers one URL per script
     *   handle, and the first registration wins — including its
     *   stale framework JS). A scoped, framework-independent reveal
     *   per tab is the only fix guaranteed to work everywhere.
     */
    public function render(string $nonceAction): void
    {
        // The pre-paint hide (assets/css/admin-tbilisi.css) and the
        // reveal logic (assets/js/admin-tbilisi.js) are enqueued by
        // \CodeOn\Core\AdminAssets on this tab.
        parent::render($nonceAction);
    }

    public function schema(): array
    {
        return [
            Field::heading('h_tb_master', __('Tbilisi-area mode', 'codeon-georgian-locations'),
                __('When enabled, checkout is restricted to Tbilisi-area locations and overrides ALL other location rules — General-tab field modes and the master Locations switch are ignored. Other WC field toggles (Country, Company, Address line 2, Postcode) keep working.', 'codeon-georgian-locations')),

            Field::checkbox('tbilisi_only_mode', __('Restrict checkout to Tbilisi area', 'codeon-georgian-locations'))
                ->default(false)
                ->description(__('When ON, the Region / Municipality / Settlement cascade is replaced by the simpler Tbilisi-area picker chosen below. When OFF, the cascade behaves per the General tab.', 'codeon-georgian-locations')),

            Field::radio('tbilisi_scope', __('Coverage', 'codeon-georgian-locations'))
                ->options([
                    TbilisiMode::SCOPE_ONLY => __('Tbilisi only — no area picker shown to customers; only the address fields appear and the order is silently filed under Tbilisi.', 'codeon-georgian-locations'),
                    TbilisiMode::SCOPE_PLUS => __('Tbilisi + surrounding areas — customer picks an Area from a single dropdown (Tbilisi or one of the settlements you select below).', 'codeon-georgian-locations'),
                ])
                ->default(TbilisiMode::SCOPE_ONLY)
                ->showWhen('tbilisi_only_mode', 'truthy', ''),

            Field::raw('tbilisi_surrounding_settlements', function ($value): void {
                $this->renderSettlementsPicker((array) ($value ?? []));
            })->showWhen('tbilisi_scope', '=', TbilisiMode::SCOPE_PLUS),
        ];
    }

    /**
     * Custom Select2-ajax multiselect over the full settlement dataset.
     * Currently-saved IDs are pre-rendered as `<option selected>` so the
     * field hydrates without a round-trip; new picks come from the
     * existing `/codeon-geo/v1/search` endpoint.
     *
     * @param list<int|string> $current
     */
    private function renderSettlementsPicker(array $current): void
    {
        $repo = Repository::instance();
        // Admin-side picker is always Georgian-only — Latin
        // transliteration in the dropdown is noise for merchants and
        // doubles every label: "ნორიო — გარდაბნის მუნიციპალიტეტი"
        // would become "ნორიო (Norio) — გარდაბნის მუნიციპალიტეტი
        // (Gardabani Municipality)".
        // The customer-facing Area dropdown still follows the merchant's
        // display_mode (resolved in TbilisiMode::areaList).
        $fmt  = new DisplayFormatter(['display_mode' => 'ka']);

        $name = 'codeon[tbilisi_surrounding_settlements]';
        $id   = 'codeon_tbilisi_surrounding_settlements';

        ?>
        <table class="form-table"><tbody>
            <tr class="codeon-row codeon-row-raw">
                <th scope="row"><label for="<?php echo esc_attr($id); ?>"><?php esc_html_e('Surrounding areas', 'codeon-georgian-locations'); ?></label></th>
                <td>
                    <select id="<?php echo esc_attr($id); ?>"
                            name="<?php echo esc_attr($name); ?>[]"
                            multiple
                            class="codeon-tbilisi-settlements"
                            data-rest-search="<?php echo esc_attr(rest_url('codeon-geo/v1/search')); ?>"
                            style="min-width: 560px;">
                        <?php
                        foreach ($current as $rawId) {
                            $sid = (int) $rawId;
                            if ($sid <= 0) {
                                continue;
                            }
                            $s = $repo->settlement($sid);
                            if ($s === null) {
                                continue;
                            }
                            // Many villages share a name, so show the
                            // municipality too, as the search results do.
                            $mun   = $repo->municipality((string) $s['municipality_id']);
                            $label = $fmt->label($s) . ($mun === null ? '' : ' — ' . $fmt->label($mun));
                            printf(
                                '<option value="%s" selected>%s</option>',
                                esc_attr((string) $sid),
                                esc_html($label)
                            );
                        }
                        ?>
                    </select>
                    <p class="description">
                        <?php esc_html_e('Type to search across all 4,394 Georgian settlements. Picked settlements join Tbilisi as Area options at checkout. Order matters only inside the dropdown — Tbilisi always renders first.', 'codeon-georgian-locations'); ?>
                    </p>
                </td>
            </tr>
        </tbody></table>
        <?php
        // The picker's script (assets/js/admin-tbilisi.js) and WooCommerce's
        // selectWoo are enqueued by \CodeOn\Core\AdminAssets on this tab.
    }
}
