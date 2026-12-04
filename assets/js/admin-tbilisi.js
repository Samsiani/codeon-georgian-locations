/**
 * CodeOn Georgian Locations — Settings → Tbilisi tab.
 *
 * 1) Reveal logic for the Tbilisi-only rows (the framework's showWhen
 *    reads the hidden 0-input of checkboxes, so this tab runs its own).
 * 2) The surrounding-settlements picker, on WooCommerce's selectWoo.
 */
(function () {
    'use strict';

    // Snapshot our rows once, then strip their showWhen attrs
    // so the framework's (broken) automatic logic ignores them
    // entirely. After this, we own visibility for these rows.
    var ourRows = [];
    Array.prototype.forEach.call(
        document.querySelectorAll(
            '[data-codeon-show="tbilisi_only_mode"], [data-codeon-show="tbilisi_scope"]'
        ),
        function (row) {
            ourRows.push({
                el:    row,
                path:  row.getAttribute('data-codeon-show'),
                value: row.getAttribute('data-codeon-show-value') || '',
            });
            row.removeAttribute('data-codeon-show');
            row.removeAttribute('data-codeon-show-op');
            row.removeAttribute('data-codeon-show-value');
        }
    );

    function masterChecked() {
        var cb = document.querySelector('input[name="codeon[tbilisi_only_mode]"][type="checkbox"]');
        return !!(cb && cb.checked);
    }
    function scopeValue() {
        var radios = document.querySelectorAll('input[name="codeon[tbilisi_scope]"]');
        for (var i = 0; i < radios.length; i++) {
            if (radios[i].checked) return radios[i].value;
        }
        return '';
    }
    function applyReveal() {
        for (var i = 0; i < ourRows.length; i++) {
            var row = ourRows[i];
            var visible;
            if (row.path === 'tbilisi_only_mode') {
                visible = masterChecked();
            } else if (row.path === 'tbilisi_scope') {
                visible = masterChecked() && scopeValue() === row.value;
            } else {
                visible = false;
            }
            row.el.style.display = visible ? '' : 'none';
        }
    }

    // Synchronous first run while still parsing — eliminates
    // the visible→hidden flicker. The rows are CSS-hidden by
    // default; this call shows the ones that should be shown.
    applyReveal();

    // Live updates as the merchant flips controls.
    document.addEventListener('change', function (e) {
        if (!e.target || !e.target.name) return;
        var n = String(e.target.name);
        if (n !== 'codeon[tbilisi_only_mode]' && n !== 'codeon[tbilisi_scope]') return;
        applyReveal();
    });
})();

(function ($) {
    if (!$ || !$.fn || !($.fn.selectWoo || $.fn.select2)) {
        if (typeof window !== 'undefined') {
            var ready = function () {
                if (window.jQuery && window.jQuery.fn && (window.jQuery.fn.selectWoo || window.jQuery.fn.select2)) {
                    init(window.jQuery);
                } else {
                    setTimeout(ready, 100);
                }
            };
            ready();
        }
        return;
    }
    init($);

    function init($) {
        var $sel = $('#codeon_tbilisi_surrounding_settlements');
        if (!$sel.length || $sel.data('codeon-init')) return;
        $sel.data('codeon-init', true);
        $sel[$.fn.selectWoo ? 'selectWoo' : 'select2']({
            width: '100%',
            containerCssClass: 'codeon-tbilisi-picker',
            dropdownCssClass:  'codeon-tbilisi-picker-dropdown',
            placeholder: (window.CodeOnTbilisiAdmin && window.CodeOnTbilisiAdmin.placeholder) || '',
            minimumInputLength: 2,
            allowClear: false,
            closeOnSelect: false,
            ajax: {
                url: $sel.data('rest-search'),
                dataType: 'json',
                delay: 200,
                data: function (params) {
                    // Force Georgian-only labels — same rationale as
                    // the pre-rendered <option> labels above. The
                    // REST controller honours ?display=ka and skips
                    // the bilingual " (Latin)" suffix.
                    return { q: params.term, limit: 30, display: 'ka' };
                },
                processResults: function (data) {
                    return {
                        results: (data || []).map(function (row) {
                            // The dataset's name_ka already
                            // appends the muni in parens for
                            // settlements that need
                            // disambiguation (ka.wikipedia
                            // convention), so row.name is
                            // already self-contained — no
                            // need to append region/muni
                            // slugs again.
                            return { id: row.id, text: row.name };
                        }),
                    };
                },
                cache: true,
            },
        });
        // Force-apply our scoping class. Select2 v4.1.0-rc.0's
        // `containerCssClass` option is unreliable (silently
        // dropped on init), so we add the class directly to the
        // rendered container after the widget mounts. All our
        // CSS rules key off this class — without it, NONE of
        // the overrides match and the picker falls back to
        // Select2's tight defaults.
        var $container = $sel.next('.select2-container');
        if ($container.length) {
            $container.addClass('codeon-tbilisi-picker');
        }
    }
})(window.jQuery);
