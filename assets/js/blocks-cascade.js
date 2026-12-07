/**
 * Checkout block cascade: Region → Municipality → Settlement.
 *
 * The block's address forms are React components fed from the
 * `wc/store/cart` data store. This script never polls and never uses a
 * MutationObserver; it works from delegated events on document:
 *
 *   - Municipality options are filtered by the chosen Region whenever the
 *     customer is about to use the select (pointerdown / focus / keydown)
 *     and right after the Region changes. Hiding <option> elements is
 *     safe: React doesn't manage their `hidden` / `disabled` attributes,
 *     and filtering at the moment of use also covers forms React has
 *     re-mounted since.
 *   - Values are changed only through the data store
 *     (setBillingAddress / setShippingAddress), never by writing to the
 *     inputs, so React renders them and sends them to the server:
 *       Region changed  → clear a Municipality from another region;
 *       Municipality    → fill in its Region, clear a Settlement that
 *                         isn't in it.
 *   - Settlement is the block's own City input. On focus it gets the
 *     settlements <datalist>, narrowed to the municipality of the same
 *     address form. `list` isn't a React-managed prop, so it stays.
 *
 * Field ids in the block: `{billing|shipping}-state`,
 * `{billing|shipping}-codeon-municipality`, `{billing|shipping}-city`.
 */
(function () {
    'use strict';

    const cfg = window.CodeOnGeoBlocks || {};
    const MUN_TO_STATE = cfg.munToState || {};
    const MUN_KEY = 'codeon/municipality';
    const DATALIST_ID = 'codeon-geo-settlements';

    function match(el, re) {
        const m = el && el.id ? re.exec(el.id) : null;
        return m ? m[1] : null;
    }
    // Each returns the address type ('billing' | 'shipping') or null.
    const munType   = el => el.tagName === 'SELECT' ? match(el, /^(billing|shipping)-codeon-municipality$/) : null;
    const stateType = el => el.tagName === 'SELECT' ? match(el, /^(billing|shipping)-state$/) : null;
    const cityType  = el => el.tagName === 'INPUT'  ? match(el, /^(billing|shipping)-city$/) : null;

    function field(type, name) {
        return document.getElementById(type + '-' + name);
    }

    function isGeorgia(type) {
        const country = field(type, 'country');
        return !country || country.value === 'GE';
    }

    function setAddress(type, patch) {
        const data = window.wp && window.wp.data;
        const store = data && data.dispatch('wc/store/cart');
        if (!store) return;
        if (type === 'billing') store.setBillingAddress(patch);
        else store.setShippingAddress(patch);
    }

    /** Hide the municipalities that aren't in the chosen Region. */
    function filterMunicipalities(type) {
        if (!cfg.filterByRegion) return;
        const mun = field(type, 'codeon-municipality');
        if (!mun) return;
        const state = field(type, 'state');
        const code = state && isGeorgia(type) ? state.value : '';
        for (const opt of mun.options) {
            if (!opt.value) continue; // placeholder
            const show = !code || MUN_TO_STATE[opt.value] === code;
            opt.hidden = !show;
            opt.disabled = !show;
        }
    }

    /** Is `name` one of the settlements of municipality `munId`? */
    function settlementIn(name, munId) {
        const dl = document.getElementById(DATALIST_ID);
        if (!dl || !name) return true; // nothing to check against
        for (const opt of dl.options) {
            if (opt.value === name && opt.dataset.mun === munId) return true;
        }
        return false;
    }

    function narrowDatalist(munId) {
        const dl = document.getElementById(DATALIST_ID);
        if (!dl) return;
        for (const opt of dl.options) {
            const show = !munId || opt.dataset.mun === munId;
            opt.disabled = !show;
            opt.hidden = !show;
        }
    }

    function onStateChange(type) {
        filterMunicipalities(type);
        const mun = field(type, 'codeon-municipality');
        const state = field(type, 'state');
        if (!mun || !mun.value || !state || !state.value) return;
        if (MUN_TO_STATE[mun.value] && MUN_TO_STATE[mun.value] !== state.value) {
            setAddress(type, { [MUN_KEY]: '', city: '' });
        }
    }

    function onMunicipalityChange(type) {
        const mun = field(type, 'codeon-municipality');
        if (!mun || !isGeorgia(type)) return;
        const patch = {};
        const code = MUN_TO_STATE[mun.value];
        const state = field(type, 'state');
        if (code && (!state || state.value !== code)) patch.state = code;
        const city = field(type, 'city');
        if (city && city.value && !settlementIn(city.value, mun.value)) patch.city = '';
        if (Object.keys(patch).length) setAddress(type, patch);
    }

    // About to open / use the Municipality select: filter it now.
    ['pointerdown', 'focus', 'keydown'].forEach(function (evt) {
        document.addEventListener(evt, function (e) {
            const type = munType(e.target);
            if (type) filterMunicipalities(type);
        }, true);
    });

    // Settlement (City) input: bind and narrow the datalist.
    document.addEventListener('focus', function (e) {
        const type = cityType(e.target);
        if (!type || !document.getElementById(DATALIST_ID)) return;
        const mun = field(type, 'codeon-municipality');
        if (!mun) return;
        if (e.target.getAttribute('list') !== DATALIST_ID) {
            e.target.setAttribute('list', DATALIST_ID);
        }
        narrowDatalist(isGeorgia(type) ? mun.value : '');
    }, true);

    // Bubble phase: React's own handler (on its root) has run by now.
    document.addEventListener('change', function (e) {
        let type = stateType(e.target);
        if (type) { onStateChange(type); return; }
        type = munType(e.target);
        if (type) onMunicipalityChange(type);
    });
})();
