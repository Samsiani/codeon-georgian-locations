/**
 * CodeOn Georgian Locations — Settings → Diagnostics: the
 * Region → Municipality → Settlement test picker.
 */
(function () {
    const data = window.CodeOnDiag || {};
    const base = data.restBase || '';
    const $r = document.getElementById('codeon-diag-region');
    const $m = document.getElementById('codeon-diag-mun');
    const $s = document.getElementById('codeon-diag-set');
    if (!$r || !$m || !$s) return;
    const labels = data.labels || { mun: '', set: '' };
    function reset(el, label) {
        while (el.firstChild) el.removeChild(el.firstChild);
        const opt = document.createElement('option');
        opt.value = '';
        opt.textContent = label;
        el.appendChild(opt);
        el.disabled = true;
    }
    function fill(el, items) {
        items.forEach(function (it) {
            const opt = document.createElement('option');
            opt.value = it.id;
            opt.textContent = it.name_ka || it.name;
            el.appendChild(opt);
        });
        el.disabled = false;
    }
    $r.addEventListener('change', async function () {
        reset($m, labels.mun);
        reset($s, labels.set);
        if (!$r.value) return;
        const resp = await fetch(base + 'regions/' + $r.value + '/municipalities');
        fill($m, await resp.json());
    });
    $m.addEventListener('change', async function () {
        reset($s, labels.set);
        if (!$m.value) return;
        const resp = await fetch(base + 'municipalities/' + $m.value + '/settlements');
        fill($s, await resp.json());
    });
})();
