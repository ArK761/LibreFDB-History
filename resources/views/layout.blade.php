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
                        </a>
                    </li>
                @endforeach
            </ul>

            <div id="librefdb-content">
                @include('librefdb-history::tabs.'.$tab)
            </div>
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
                }).catch(function () {});
        }

        setInterval(countdown, 15000);
        setInterval(function () {
            if (document.hidden) return; // do not poll in background tabs
            fetch(stateUrl, {credentials: 'same-origin', headers: {'Accept': 'application/json'}})
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    if (d.state !== known) { known = d.state; refresh(); }
                }).catch(function () {});
        }, 20000);
    })();
</script>
@if($netboxOn ?? false)
<script>
    /* NetBox (read only): fill the NetBox column for the visible MACs (one request), "circle" = live detail. */
    (function () {
        var url = @js(url('plugin/librefdb-history').'?tab=search');
        var L = @js(['not_found' => $t('netbox.not_found'), 'open' => $t('netbox.open'), 'tenant' => $t('netbox.tenant'), 'site' => $t('netbox.site'), 'role' => $t('netbox.role'), 'via' => $t('netbox.via')]);
        function esc(v) { var d = document.createElement('div'); d.textContent = v == null ? '' : String(v); return d.innerHTML; }
        function short(list) {
            if (!list || !list.length) return '<span class="text-muted">—</span>';
            return list.map(function (m) {
                var name = m.url ? '<a href="' + esc(m.url) + '" target="_blank" rel="noopener">' + esc(m.name) + '</a>' : esc(m.name);
                return name + (m.tenant ? ' <small class="text-muted">· ' + esc(m.tenant) + '</small>' : '');
            }).join('<br>');
        }
        function detail(list) {
            if (!list || !list.length) return '<span class="text-muted"><i class="fa fa-times"></i> ' + esc(L.not_found) + '</span>';
            return list.map(function (m) {
                var parts = [];
                if (m.tenant) parts.push(esc(L.tenant) + ': <strong>' + esc(m.tenant) + '</strong>');
                if (m.site) parts.push(esc(L.site) + ': ' + esc(m.site));
                if (m.role) parts.push(esc(L.role) + ': ' + esc(m.role));
                if (m.type) parts.push(esc(m.type));
                if (m.status) parts.push(esc(m.status));
                return '<strong>' + esc(m.name) + '</strong> <small class="text-muted">(' + esc(m.object) + ')</small> &nbsp; ' + parts.join(' &middot; ')
                    + ' &nbsp; <small class="text-muted">' + esc(L.via) + ' ' + esc(m.via) + '</small>'
                    + (m.url ? ' &nbsp; <a href="' + esc(m.url) + '" target="_blank" rel="noopener">' + esc(L.open) + ' <i class="fa fa-external-link"></i></a>' : '');
            }).join('<br>');
        }
        function get(mode, macs) {
            return fetch(url + '&netbox=' + mode + '&macs=' + encodeURIComponent(macs.join(',')), {credentials: 'same-origin', headers: {'Accept': 'application/json'}})
                .then(function (r) { return r.json(); });
        }
        window.librefdbNetboxFill = function () {
            var cells = Array.prototype.slice.call(document.querySelectorAll('.librefdb-nb-cell:not([data-done])'));
            if (!cells.length) return;
            cells.forEach(function (c) { c.dataset.done = '1'; });
            get('lookup', cells.map(function (c) { return c.dataset.mac; })).then(function (d) {
                cells.forEach(function (c) {
                    c.innerHTML = d.error ? '<span class="text-warning" title="' + esc(d.error) + '"><i class="fa fa-exclamation-triangle"></i></span>' : short((d.results || {})[c.dataset.mac]);
                });
            }).catch(function () { cells.forEach(function (c) { c.innerHTML = '<i class="fa fa-exclamation-triangle text-warning"></i>'; }); });
        };
        document.addEventListener('click', function (ev) {
            var a = ev.target.closest('.librefdb-nb-live');
            if (!a) return;
            ev.preventDefault();
            var tr = a.closest('tr'), next = tr.nextElementSibling;
            if (next && next.classList.contains('librefdb-nb-detail')) { next.remove(); return; }
            var row = document.createElement('tr');
            row.className = 'librefdb-nb-detail';
            row.innerHTML = '<td colspan="' + tr.children.length + '" style="background: rgba(0,163,163,.08); padding-left: 30px"><i class="fa fa-spinner fa-spin"></i> NetBox…</td>';
            tr.after(row);
            get('live', [a.dataset.mac]).then(function (d) {
                row.firstChild.innerHTML = 'NetBox: ' + (d.error ? '<span class="text-danger">' + esc(d.error) + '</span>' : detail((d.results || {})[a.dataset.mac]));
                var cell = tr.querySelector('.librefdb-nb-cell');
                if (cell && !d.error) cell.innerHTML = short((d.results || {})[a.dataset.mac]);
            }).catch(function () { row.firstChild.innerHTML = '<span class="text-danger">NetBox ?</span>'; });
        });
        window.librefdbNetboxFill();
    })();
</script>
@endif
@endsection
