@php
    $macLink = function ($hex) {
        $m = strtoupper(implode(':', str_split($hex, 2)));
        return '<a href="'.e(url('plugin/librefdb-history').'?tab=mac&mac='.$hex).'"><code>'.e($m).'</code></a> '
            .'<a href="#" class="librefdb-copy" data-copy="'.e($m).'"><i class="fa fa-clipboard"></i></a>';
    };
    $res = fn ($r) => match ($r) {
        'same' => '<span class="text-muted">'.e($t('watch.r_same')).'</span>',
        'changed' => '<span class="text-warning"><i class="fa fa-pencil"></i> '.e($t('watch.r_changed')).'</span>',
        'gone' => '<span class="text-danger"><i class="fa fa-trash"></i> '.e($t('watch.r_gone')).'</span>',
        'found' => '<span class="text-success"><i class="fa fa-check"></i> '.e($t('watch.r_found')).'</span>',
        'not_found' => '<span class="text-muted">'.e($t('watch.r_not_found')).'</span>',
        default => '<span class="text-muted">'.e($t('watch.r_wait')).'</span>',
    };
    $hm = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->format('d.m. H:i') : '—';
    $every = (int) $settings['netbox_watch'];
@endphp
<div id="librefdb-results">
@if($dbError)<div class="alert alert-danger">{{ $dbError }}</div>@endif

<p>
    @if($every > 0)
        <i class="fa fa-eye"></i> {{ $t('netbox.watch_every', ['min' => $every]) }}
        @if((int) $settings['netbox_watch_mac']) · {{ $t('netbox.watch_mac_on') }} @if($settings['netbox_watch_mac_skip'] !== '')({{ $t('netbox.watch_mac_skip') }} {{ $settings['netbox_watch_mac_skip'] }})@endif @endif
    @else
        <span class="text-warning"><i class="fa fa-pause"></i> {{ $t('watch.off') }}</span>
        @if($isAdmin)<a href="{{ url('plugin/librefdb-history') }}?tab=settings">{{ $t('tab.settings') }}</a>@endif
    @endif
    @if($nbState)
        @if($nbState['running']) · <span class="text-info"><i class="fa fa-refresh fa-spin"></i> {{ $t('netbox.st_running') }}</span>@endif
        @if($nbState['checked']) · {{ $t('netbox.watch_last') }} {{ $nbState['checked'] }}@endif
        @if($nbState['index']) · NetBox index {{ $nbState['index'] }}@if($nbState['next']), {{ $t('netbox.st_next') }} ~{{ $nbState['next'] }}@endif @endif
    @endif
</p>

<div class="panel panel-default">
    <div class="panel-heading"><strong>{{ $t('watch.by_id') }}</strong> <span class="badge">{{ count($wById) }}</span>
        <small class="text-muted">{{ $t('watch.by_id_help') }}</small></div>
    <table class="table table-condensed table-striped librefdb-grid" data-grid="watch-id" style="margin-bottom: 0">
        <thead><tr><th data-col="mac">MAC</th><th data-col="nb">NetBox</th><th data-col="reason">{{ $t('watch.reason') }}</th>
            <th data-col="since">{{ $t('watch.since') }}</th><th data-col="until">{{ $t('watch.until') }}</th><th data-col="checked">{{ $t('netbox.watch_last') }}</th><th data-col="result">{{ $t('watch.result') }}</th></tr></thead>
        <tbody>
        @forelse($wById as $w)
            <tr><td style="white-space: nowrap">{!! $macLink($w->mac_address) !!}</td>
                <td>@if($w->url)<a href="{{ $w->url }}" target="_blank" rel="noopener">{{ $w->name }} <i class="fa fa-external-link"></i></a>@else{{ $w->name ?? $w->object.' #'.$w->object_id }}@endif
                    <br><small class="text-muted">{{ $w->object }} #{{ $w->object_id }}</small></td>
                <td>{{ $t('netbox.w_'.$w->reason) }}</td><td style="white-space: nowrap">{{ $hm($w->since) }}</td>
                <td style="white-space: nowrap">{{ $w->until ? $hm($w->until) : $t('watch.until_refresh') }}</td>
                <td style="white-space: nowrap">{{ $hm($w->checked_at) }}</td><td>{!! $res($w->result) !!}</td></tr>
        @empty
            <tr><td colspan="7" class="text-muted">{{ $t('watch.none') }}</td></tr>
        @endforelse
        </tbody>
    </table>
</div>

<div class="panel panel-default">
    <div class="panel-heading"><strong>{{ $t('watch.by_mac') }}</strong> <span class="badge">{{ count($wByMac) }}</span>
        <small class="text-muted">{{ $t('watch.by_mac_help') }}</small></div>
    <table class="table table-condensed table-striped librefdb-grid" data-grid="watch-mac" style="margin-bottom: 0">
        <thead><tr><th data-col="mac">MAC</th><th data-col="vendor">{{ $t('col.vendor') }}</th><th data-col="vlan">VLAN</th><th data-col="reason">{{ $t('watch.reason') }}</th>
            <th data-col="since">{{ $t('watch.since') }}</th><th data-col="until">{{ $t('watch.until') }}</th><th data-col="checked">{{ $t('netbox.watch_last') }}</th><th data-col="result">{{ $t('watch.result') }}</th></tr></thead>
        <tbody>
        @forelse($wByMac as $w)
            <tr><td style="white-space: nowrap">{!! $macLink($w->mac_address) !!}</td><td>{{ $w->vendor }}</td><td>{{ $w->vlan }}</td>
                <td>{{ $t('netbox.w_'.$w->reason) }}</td><td style="white-space: nowrap">{{ $hm($w->since) }}</td>
                <td style="white-space: nowrap">{{ $w->until ? $hm($w->until) : $t('watch.until_refresh') }}</td>
                <td style="white-space: nowrap">{{ $hm($w->checked_at) }}</td><td>{!! $res($w->result) !!}</td></tr>
        @empty
            <tr><td colspan="8" class="text-muted">{{ $t('watch.none') }}</td></tr>
        @endforelse
        </tbody>
    </table>
</div>

<div class="panel panel-default">
    <div class="panel-heading"><strong>{{ $t('watch.log') }}</strong></div>
    <table class="table table-condensed table-striped librefdb-grid" data-grid="watch-log" style="margin-bottom: 0">
        <thead><tr><th data-col="at">{{ $t('watch.at') }}</th><th data-col="by_id" class="text-right">{{ $t('watch.by_id_short') }}</th>
            <th data-col="by_mac" class="text-right">{{ $t('watch.by_mac_short') }}</th><th data-col="found" class="text-right">{{ $t('watch.r_found') }}</th>
            <th data-col="changed" class="text-right">{{ $t('watch.r_changed') }}</th><th data-col="error"></th></tr></thead>
        <tbody>
        @forelse($wLog as $l)
            <tr><td style="white-space: nowrap">{{ $hm($l->at) }}</td><td class="text-right">{{ $l->by_id }}</td><td class="text-right">{{ $l->by_mac }}</td>
                <td class="text-right">{{ $l->found }}</td><td class="text-right">{{ $l->changed }}</td><td class="text-danger small">{{ $l->error }}</td></tr>
        @empty
            <tr><td colspan="6" class="text-muted">{{ $t('watch.no_log') }}</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
</div>
