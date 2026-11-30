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
@endsection
