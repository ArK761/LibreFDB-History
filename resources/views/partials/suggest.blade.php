{{-- Predictive search + dropdown arrow for every input with class librefdb-suggest (data-suggest = field type). --}}
<script>
    (function () {
        var base = @js(url('plugin/librefdb-history').'?tab=search');
        document.querySelectorAll('.librefdb-suggest').forEach(function (input) {
            var list = document.createElement('datalist');
            list.id = 'librefdb-list-' + input.name;
            input.setAttribute('list', list.id);
            input.parentNode.appendChild(list);
            var timer = null, last = '';
            var load = function (force) {
                clearTimeout(timer);
                var q = input.value.trim();
                if (!force && q === last) return;
                timer = setTimeout(function () {
                    last = q;
                    // VLAN list: the arrow on "422" offers the NEXT VLAN ("422, …"), not only 422 again
                    var qq = q;
                    if (force && input.dataset.suggest === 'vlan' && q !== '' && !/,\s*$/.test(q)) qq = q + ', ';
                    var url = base + '&suggest=' + input.dataset.suggest + '&q=' + encodeURIComponent(qq);
                    var sw = document.querySelector('input[name=switch]');
                    if (input.dataset.suggest === 'port' && sw && sw.value) url += '&switch=' + encodeURIComponent(sw.value);
                    fetch(url, {credentials: 'same-origin', headers: {'Accept': 'application/json'}})
                        .then(function (r) { return r.json(); })
                        .then(function (items) {
                            list.innerHTML = '';
                            items.forEach(function (it) {
                                var o = document.createElement('option');
                                o.value = it.value;
                                if (it.label !== it.value) o.label = it.label;
                                if (it.label !== it.value) o.textContent = it.label;
                                list.appendChild(o);
                            });
                            if (force && input.showPicker) { try { input.showPicker(); } catch (e) {} }
                        }).catch(function () {});
                }, force ? 0 : 250);
            };
            input.addEventListener('input', function () { var f = input.dataset.force === '1'; input.dataset.force = ''; load(f); });
            input.addEventListener('focus', function () { if (input.value.trim() === '') load(true); });
        });
        document.querySelectorAll('.librefdb-open').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var input = btn.closest('.input-group').querySelector('input');
                input.focus();
                input.dispatchEvent(new Event('librefdb-open'));
            });
        });
        document.querySelectorAll('.librefdb-suggest').forEach(function (input) {
            input.addEventListener('librefdb-open', function () {
                // force full list for the current text
                var e = new Event('input'); input.dataset.force = '1'; input.dispatchEvent(e);
            });
        });
    })();
</script>
