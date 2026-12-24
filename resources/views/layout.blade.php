@php
    $t = fn ($k, $r = []) => \ArK761\LibreFdbHistory\Support\T::get($k, $r);
    $offMin = (int) ($settings['offline_after'] ?? 20);
    $tipOn = $t('state.online_tip', ['minutes' => $offMin]);
    $tipOff = $t('state.offline_tip', ['minutes' => $offMin]);
@endphp
@extends('layouts.librenmsv1')

@section('title', 'LibreFDB-History')

@section('content')
<div class="container-fluid">
    <div class="row">
        <div class="col-md-12">
            <h3 style="margin-top: 0">
                <i class="fa fa-history"></i> LibreFDB-History
                <small>v{{ $version }}</small>
            </h3>

            <p class="text-muted small" style="margin: -5px 0 10px" id="librefdb-header">
                <i class="fa fa-refresh"></i> {{ $t('header.next_sync') }}:
                @if($nextSync)
                    <strong>{{ $nextSync->format('H:i') }}</strong>
                    (<span id="librefdb-countdown" data-next="{{ $nextSync->getTimestamp() }}">{{ $t('header.in_minutes', ['minutes' => max(0, (int) ceil(now()->diffInSeconds($nextSync, false) / 60))]) }}</span>)
                @else
                    ?
                @endif
                @if($headerRun)
                    &nbsp;·&nbsp; {{ $t('header.last_sync') }}:
                    {{ \Illuminate\Support\Carbon::parse($headerRun->started_at)->format('H:i') }}
                    @if($headerRun->finished_at)
                        , {{ \Illuminate\Support\Carbon::parse($headerRun->started_at)->diffInSeconds(\Illuminate\Support\Carbon::parse($headerRun->finished_at), true) }} s
                    @endif
                    <span class="label label-{{ $headerRun->status === 'ok' ? 'success' : ($headerRun->status === 'error' ? 'danger' : 'info') }}">{{ $headerRun->status }}</span>
                @endif
            </p>

            <ul class="nav nav-tabs" style="margin-bottom: 15px">
                @foreach($tabs as $name => $icon)
                    <li role="presentation" class="{{ $tab === $name ? 'active' : '' }}">
                        <a href="{{ url('plugin/librefdb-history') }}?tab={{ $name }}">
                            <i class="fa {{ $icon }} fa-fw"></i> {{ $t('tab.'.$name) }}
                            @if($name === 'install' && ($installRed ?? 0) > 0)<span class="label label-danger" title="{{ $t('install.s_red') }}">{{ $installRed }}</span>@endif
                            @if($name === 'soho' && ($sohoAttn ?? 0) > 0)<span class="label label-danger" title="{{ $t('soho.attention') }}">{{ $sohoAttn }}</span>@endif
                        </a>
                    </li>
                @endforeach
            </ul>

            <div id="librefdb-content">
                @include('librefdb-history::tabs.'.$tab)
            </div>
            @include('librefdb-history::partials.grid')
        </div>
    </div>
</div>
<script>
    /* Dynamic page: countdown in the header + silent data refresh after every synchronization (no F5). */
    (function () {
        var tab = @js($tab);
        var tpl = @js($t('header.in_minutes', ['minutes' => '__M__']));
        var stateUrl = @js(url('plugin/librefdb-history').'?tab='.$tab.'&poll=state');
        var known = @js($dataState ?? '');

        function countdown() {
            var el = document.getElementById('librefdb-countdown');
            if (!el) return;
            var min = Math.max(0, Math.ceil((parseInt(el.dataset.next, 10) * 1000 - Date.now()) / 60000));
            el.textContent = tpl.replace('__M__', min);
        }

        function swap(doc, id) {
            var fresh = doc.getElementById(id), old = document.getElementById(id);
            if (fresh && old) old.innerHTML = fresh.innerHTML;
        }

        function refresh() {
            fetch(window.location.href, {credentials: 'same-origin'})
                .then(function (r) { return r.text(); })
                .then(function (html) {
                    var doc = new DOMParser().parseFromString(html, 'text/html');
                    swap(doc, 'librefdb-header');
                    // only data parts - forms (search criteria, settings) keep what the user typed
                    if (tab === 'search' || tab === 'stats') swap(doc, 'librefdb-results');
                    else if (tab === 'overview' || tab === 'sync') swap(doc, 'librefdb-content');
                    countdown();
                    if (window.librefdbNetboxFill) window.librefdbNetboxFill();
                    if (window.librefdbGrid) window.librefdbGrid();
                }).catch(function () {});
        }

        setInterval(countdown, 15000);
        setInterval(function () {
            if (document.hidden) return; // do not poll in background tabs
            fetch(stateUrl, {credentials: 'same-origin', headers: {'Accept': 'application/json'}})
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    if (d.state === known) return;
                    // something is expanded by the user (NetBox detail, switch list) -> do not replace the data now,
                    // try again at the next check, after it is closed
                    var expanded = document.querySelector('.librefdb-nb-detail')
                        || Array.prototype.some.call(document.querySelectorAll('[id^="librefdb-vsw-"]'), function (r) { return r.style.display !== 'none'; });
                    if (expanded) return;
                    known = d.state;
                    refresh();
                }).catch(function () {});
        }, 20000);
    })();
</script>
@if($netboxOn ?? false)
<script>
    /* NetBox (read only): fill the NetBox column for the visible MACs (one request), "circle" = live detail. */
    (function () {
        var url = @js(url('plugin/librefdb-history').'?tab=search');
        var L = @js(['not_found' => $t('netbox.not_found'), 'open' => $t('netbox.open'), 'tenant' => $t('netbox.tenant'), 'site' => $t('netbox.site'), 'role' => $t('netbox.role'), 'via' => $t('netbox.via'), 'deleted' => $t('netbox.deleted'), 'removed' => $t('netbox.removed'), 'now_has' => $t('netbox.now_has'), 'former' => $t('device.former'), 'since' => $t('netbox.since'), 'changes' => $t('netbox.changes'), 'all_fields' => $t('netbox.all_fields'), 'src_db' => $t('netbox.src_db'), 'src_live' => $t('netbox.src_live')]);
        var F = @js(\ArK761\LibreFdbHistory\Support\T::fields());
        // when the NetBox index was read / is read next, and whether this MAC is searched by MAC - shown only where a MAC has no NetBox object
        var IDX = @js(($nbIdx ?? null) ? \ArK761\LibreFdbHistory\Support\NetBoxTip::lines($nbIdx, null, $t) : []);
        var W = @js((object) collect(($nbIdx ?? [])['watch'] ?? [])->map(fn ($w, $m) => \ArK761\LibreFdbHistory\Support\NetBoxTip::watch($w, $t))->all());
        var NOW_W = @js((($nbIdx ?? [])['every'] ?? 0) > 0 ? $t('netbox.idx_nowatch') : null);
        function tip(mac) { var w = W[mac] || NOW_W; return (w ? [w] : []).concat(IDX); }
        var IDXH = @js($t('netbox.idx_now'));
        var COLS = @js(array_values(array_filter(array_map('trim', explode(',', (string) ($settings['netbox_columns'] ?? 'tenant'))))));
        function attr(m, k) { return ['tenant', 'site', 'role', 'type', 'status', 'field'].indexOf(k) >= 0 ? (k === 'field' ? m.via : m[k]) : (m.details || {})[k]; }
        // chosen fields for this object ("dcim/devices|site" = only that object, plain "tenant" = every object)
        function chosenFor(m) {
            var out = [];
            COLS.forEach(function (k) {
                var p = k.split('|');
                if (p.length === 2) { if (p[0] === m.object) out.push(p[1]); } else out.push(k);
            });
            return out.filter(function (k, i) { return out.indexOf(k) === i; });
        }
        function pretty(k) { // NetBox-like name for fields without a known label
            return F[k] || k.replace(/_count$/, 's').replace(/_/g, ' ').replace(/\bip(\d?)\b/g, function (x, n) { return n ? 'IPv' + n : 'IP'; }).replace(/^./, function (c) { return c.toUpperCase(); });
        }
        function label(k) { return k.indexOf('cf: ') === 0 ? esc(k.substr(4)) + ' <small class="text-muted">(cf)</small>' : esc(pretty(k)); }
        function row(k, v) {
            return '<tr><td class="text-muted" style="padding: 1px 14px 1px 0; white-space: nowrap">' + label(k) + '</td><td style="padding: 1px 0">'
                + (v === '' || v == null ? '<span class="text-muted">—</span>' : esc(v)) + '</td></tr>';
        }
        // detail: ONLY the chosen fields (always shown, "—" when this device does not have it)
        function infoTable(m) {
            var chosen = chosenFor(m), all = m.details || {};
            var html = chosen.length ? '<table class="table table-condensed" style="margin: 4px 0 0; width: auto; background: transparent">'
                + chosen.map(function (k) { return row(k, attr(m, k)); }).join('') + '</table>' : '';
            return html;
        }
        function details(o) {
            var keys = Object.keys(o || {}).filter(function (k) { return o[k] !== '' && o[k] != null; });
            if (!keys.length) return '';
            return '<table class="table table-condensed" style="margin: 4px 0 0; width: auto; background: transparent">' + keys.map(function (k) {
                var label = k.indexOf('cf: ') === 0 ? k.substr(4) + ' <small class="text-muted">(cf)</small>' : esc(F[k] || k);
                return '<tr><td class="text-muted" style="padding: 1px 12px 1px 0">' + label + '</td><td style="padding: 1px 0">' + esc(o[k]) + '</td></tr>';
            }).join('') + '</table>';
        }
        function d(v) { return v ? String(v).substr(0, 10).split('-').reverse().join('.') : ''; }
        function esc(v) { var d = document.createElement('div'); d.textContent = v == null ? '' : String(v); return d.innerHTML; }
        // only names that really differ from the current one (other changes are in the detail)
        function formerNames(m) {
            var seen = {}, names = (m.history || []).map(function (h) { return h.name; }).filter(function (n) {
                if (!n || n === m.name || seen[n]) return false; seen[n] = 1; return true;
            });
            return names.length ? '<br><small class="text-muted"><i class="fa fa-pencil"></i> ' + esc(L.former) + ': ' + names.slice(0, 2).map(esc).join(', ') + '</small>' : '';
        }
        // object still exists in NetBox, only this MAC is no longer on it
        function removedLabel(m) {
            return '<span class="label label-warning" title="' + esc(L.removed + ' ' + d(m.deleted) + (m.now_macs && m.now_macs.length ? '\n' + L.now_has + ': ' + m.now_macs.join(', ') : '')) + '"><i class="fa fa-exchange"></i> ' + esc(L.removed) + '</span>'
                + (m.now_macs && m.now_macs.length ? '<br><small class="text-muted">' + esc(L.now_has) + ': ' + m.now_macs.map(esc).join(', ') + '</small>' : '');
        }
        function short(list, mac) {
            if (!list || !list.length) return '<span class="text-muted"' + (IDX.length ? ' title="' + esc(tip(mac).concat(IDXH).join('\n')).replace(/"/g, '&quot;') + '" style="cursor: help; white-space: nowrap">— <i class="fa fa-clock-o"></i>' : '>—') + '</span>';
            return list.map(function (m) {
                var name = m.url && (!m.deleted || m.removed) ? '<a href="' + esc(m.url) + '" target="_blank" rel="noopener">' + esc(m.name) + '</a>' : esc(m.name);
                if (m.removed) return '<span class="text-muted">' + name + '</span> ' + removedLabel(m) + formerNames(m);
                return (m.deleted ? '<s class="text-muted">' + name + '</s> <span class="label label-default" title="' + esc(L.deleted) + ' ' + d(m.deleted) + '"><i class="fa fa-trash"></i></span>' : name)
                    + formerNames(m);
            }).join('<br>');
        }
        function detail(list, mac) {
            if (!list || !list.length) return '<span class="text-muted"><i class="fa fa-times"></i> ' + esc(L.not_found) + '</span>' + (IDX.length ? '<br><small class="text-muted"><i class="fa fa-clock-o"></i> ' + esc(tip(mac).join(' · ')) + '</small>' : '');
            return list.map(function (m) {
                var hist = (m.history || []).map(function (h) {
                    var ch = (h.changes || []).map(function (c) {
                        return '<strong>' + esc(F[c.what] || c.what) + '</strong>: ' + esc(c.from == null || c.from === '' ? '—' : c.from) + ' → ' + esc(c.to == null || c.to === '' ? '—' : c.to);
                    }).join('; ');
                    return '<li><small class="text-muted">' + d(h.from) + ' – ' + d(h.to) + '</small> ' + (ch || esc(h.name)) + '</li>';
                }).join('');
                return '<strong>' + esc(m.name) + '</strong>'
                    + (m.removed ? ' &nbsp; ' + removedLabel(m) : (m.deleted ? ' &nbsp; <span class="label label-default"><i class="fa fa-trash"></i> ' + esc(L.deleted) + ' ' + d(m.deleted) + '</span>' : ''))
                    + (m.url && (!m.deleted || m.removed) ? ' &nbsp; <a href="' + esc(m.url) + '" target="_blank" rel="noopener">' + esc(L.open) + ' <i class="fa fa-external-link"></i></a>' : '')
                    + '<br><small class="text-muted">' + esc(m.object) + ' #' + esc(m.id) + ' · ' + esc(L.via) + ': <strong>' + esc(m.via || '—') + '</strong>'
                    + (m.since ? ' · ' + esc(L.since) + ' ' + d(m.since) : '') + '</small>'
                    + infoTable(m);
            }).join('<br>');
        }
        function get(mode, macs) {
            return fetch(url + '&netbox=' + mode + '&macs=' + encodeURIComponent(macs.join(',')), {credentials: 'same-origin', headers: {'Accept': 'application/json'}})
                .then(function (r) { return r.json(); });
        }
        // tooltip of the live-lookup icon: "not searched separately" only for a MAC without a NetBox object
        function markTip(tr, mac, list) {
            var a = tr && tr.querySelector('.librefdb-nb-live');
            if (!a || !NOW_W || W[mac]) return;
            a.title = a.title.replace('\n' + NOW_W, '');
            if (!list || !list.length) a.title = a.title.replace('\n', '\n' + NOW_W + '\n');
        }
        window.librefdbNetboxFill = function () {
            var cells = Array.prototype.slice.call(document.querySelectorAll('.librefdb-nb-cell:not([data-done])'));
            if (!cells.length) return;
            cells.forEach(function (c) { c.dataset.done = '1'; });
            get('lookup', cells.map(function (c) { return c.dataset.mac; })).then(function (d) {
                cells.forEach(function (c) {
                    c.innerHTML = d.error ? '<span class="text-warning" title="' + esc(d.error) + '"><i class="fa fa-exclamation-triangle"></i></span>' : short((d.results || {})[c.dataset.mac], c.dataset.mac);
                    if (!d.error) markTip(c.closest('tr'), c.dataset.mac, (d.results || {})[c.dataset.mac]);
                });
            }).catch(function () { cells.forEach(function (c) { c.innerHTML = '<i class="fa fa-exclamation-triangle text-warning"></i>'; }); });
        };
        // arrow = data stored in the plugin DB, circle = live from NetBox (also updates the plugin DB)
        document.addEventListener('click', function (ev) {
            var a = ev.target.closest('.librefdb-nb-live, .librefdb-nb-db');
            if (!a) return;
            ev.preventDefault();
            var live = a.classList.contains('librefdb-nb-live');
            var tr = a.closest('tr'), next = tr.nextElementSibling;
            var arrow = tr.querySelector('.librefdb-nb-db i');
            if (next && next.classList.contains('librefdb-nb-detail')) {
                var same = next.dataset.mode === (live ? 'live' : 'db');
                next.remove();
                if (arrow) arrow.className = 'fa fa-caret-right';
                if (same) return; // same button again = close
            }
            var row = document.createElement('tr');
            row.className = 'librefdb-nb-detail';
            row.dataset.mode = live ? 'live' : 'db';
            row.innerHTML = '<td colspan="' + tr.children.length + '" style="background: rgba(0,163,163,.08); padding-left: 30px"><i class="fa fa-spinner fa-spin"></i> NetBox…</td>';
            tr.after(row);
            if (arrow) arrow.className = 'fa fa-caret-down';
            get(live ? 'live' : 'lookup', [a.dataset.mac]).then(function (res) {
                var list = (res.results || {})[a.dataset.mac];
                var src = live
                    ? '<span class="label label-success"><i class="fa fa-refresh"></i> ' + esc(L.src_live) + '</span> '
                    : '<span class="label label-default"><i class="fa fa-database"></i> ' + esc(L.src_db) + (list && list[0] && list[0].checked ? ' ' + d(list[0].checked) + ' ' + String(list[0].checked).substr(11, 5) : '') + '</span> ';
                row.firstChild.innerHTML = src + (res.error ? '<span class="text-danger">' + esc(res.error) + '</span>' : detail(list, a.dataset.mac));
                var cell = tr.querySelector('.librefdb-nb-cell');
                if (cell && !res.error) cell.innerHTML = short(list, a.dataset.mac);
                if (!res.error) markTip(tr, a.dataset.mac, list);
            }).catch(function () { row.firstChild.innerHTML = '<span class="text-danger">NetBox ?</span>'; });
        });
        window.librefdbNetboxFill();
    })();
</script>
@endif
@endsection
<script>
    // copy button next to every MAC (works also over plain http)
    document.addEventListener('click', function (ev) {
        var b = ev.target.closest('.librefdb-copy');
        if (!b) return;
        ev.preventDefault();
        var t = b.dataset.copy, icon = b.innerHTML;
        var done = function () { b.innerHTML = '<i class="fa fa-check text-success"></i>'; setTimeout(function () { b.innerHTML = icon; }, 1200); };
        if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(t).then(done); return; }
        var a = document.createElement('textarea'); a.value = t; a.style.position = 'fixed'; a.style.opacity = '0';
        document.body.appendChild(a); a.select(); document.execCommand('copy'); a.remove(); done();
    });
</script>
<style>.librefdb-copy { color: #aaa; margin-left: 2px; } .librefdb-copy:hover { color: #337ab7; }</style>
