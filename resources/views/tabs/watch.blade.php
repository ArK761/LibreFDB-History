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
    $gear = function ($w, $kind) use ($t, $isAdmin, $settings, $hm) {
        // known and unknown MACs have their own global interval and choices
        $every = (int) $settings[$kind === 'mac' ? 'netbox_watch_mac_every' : 'netbox_watch'];
        $choices = $kind === 'mac' ? \ArK761\LibreFdbHistory\Support\PluginSettings::OPTIONS['netbox_watch_mac_every'] : [1, 2, 5, 10, 15, 30, 60];
        $own = $w->every ? $t('netbox.watch_every', ['min' => $w->every]) : $t('netbox.watch_every', ['min' => $every]).' ('.$t('watch.global').')';
        $html = '<span class="small">'.e($own).($w->custom ? ' · <span class="text-info">'.e($t('watch.individual')).'</span>' : '').'</span>';
        if ($isAdmin) {
            $id = 'g'.md5($kind.($w->object ?? '').($w->object_id ?? '').$w->mac_address);
            $html .= ' <a href="#" class="librefdb-gear" data-target="'.$id.'" title="'.e($t('watch.settings')).'"><i class="fa fa-cog"></i></a>'
                .'<form method="post" action="'.e(url('plugin/librefdb-history').'?tab=watch').'" id="'.$id.'" class="form-inline librefdb-gear-form" style="display: none; margin-top: 4px">'
                .'<input type="hidden" name="_token" value="'.e(csrf_token()).'"><input type="hidden" name="action" value="watch_set"><input type="hidden" name="kind" value="'.$kind.'">'
                .'<input type="hidden" name="mac" value="'.e($w->mac_address).'"><input type="hidden" name="object" value="'.e($w->object ?? '').'"><input type="hidden" name="object_id" value="'.e($w->object_id ?? '').'">'
                .'<select name="every" class="form-control input-sm"><option value="0">'.e($t('watch.global')).' ('.$every.' min)</option>';
            foreach ($choices as $m) {
                $html .= '<option value="'.$m.'"'.((int) $w->every === $m ? ' selected' : '').'>'.e($t('netbox.watch_every', ['min' => $m])).'</option>';
            }
            $html .= '</select> <select name="until_mode" class="form-control input-sm">'
                .'<option value="keep">'.e($t('watch.m_keep')).'</option><option value="cycles">'.e($t('watch.m_cycles')).'</option>'
                .'<option value="hours">'.e($t('watch.m_hours')).'</option><option value="eod">'.e($t('netbox.u_eod')).'</option>'
                .'<option value="24h">'.e($t('watch.m_24h')).'</option><option value="stop">⏹ '.e($t('watch.m_stop')).'</option></select>'
                .' <input type="number" name="until_n" value="5" min="1" max="1000" class="form-control input-sm" style="width: 70px">'
                .' <button type="submit" class="btn btn-primary btn-sm"><i class="fa fa-save"></i></button>'
                .'<div class="help-block small" style="margin: 2px 0 0">'.e($t('watch.max24')).'</div></form>';
        }

        return $html;
    };
@endphp
<div id="librefdb-results">
@if($dbError)<div class="alert alert-danger">{{ $dbError }}</div>@endif

@php
    $uLabel = fn ($pre) => match ((string) $settings[$pre.'until']) {
        'cycles' => (int) $settings[$pre.'cycles'].' × '.max(5, (int) $settings['netbox_refresh']).' min',
        'eod' => $t('netbox.u_eod'),
        'refresh' => $t('netbox.cy_refresh', ['min' => max(5, (int) $settings['netbox_refresh'])]),
        default => $t('netbox.u_h', ['h' => $settings[$pre.'until']]),
    };
@endphp
<p>
    <i class="fa fa-check-circle text-success"></i> <strong>{{ $t('netbox.known') }}:</strong>
    @if((int) $settings['netbox_watch'] > 0){{ $t('netbox.watch_every', ['min' => $settings['netbox_watch']]) }}, {{ $uLabel('netbox_watch_') }}@else<span class="text-muted">{{ $t('netbox.watch_off') }}</span>@endif
    &nbsp;·&nbsp; <i class="fa fa-question-circle text-warning"></i> <strong>{{ $t('netbox.unknown') }}:</strong>
    @if((int) $settings['netbox_watch_mac']){{ $t('netbox.watch_every', ['min' => $settings['netbox_watch_mac_every']]) }}, {{ $uLabel('netbox_watch_mac_') }}@if($settings['netbox_watch_mac_skip'] !== '') ({{ $t('netbox.watch_mac_skip') }} {{ $settings['netbox_watch_mac_skip'] }})@endif
    @else<span class="text-muted">{{ $t('netbox.watch_off') }}</span>@endif
    @if($isAdmin) <a href="{{ url('plugin/librefdb-history') }}?tab=settings" title="{{ $t('tab.settings') }}"><i class="fa fa-cog"></i></a>@endif
    @if($nbState)
        <br><span class="text-muted">
        @if($nbState['running'])<span class="text-info"><i class="fa fa-refresh fa-spin"></i> {{ $t('netbox.st_running') }}</span> · @endif
        @if($nbState['checked']){{ $t('netbox.watch_last') }} {{ $nbState['checked'] }} · @endif
        @if($nbState['index'])NetBox index {{ $nbState['index'] }}@if($nbState['next']), {{ $t('netbox.st_next') }} ~{{ $nbState['next'] }}@endif @endif
        </span>
    @endif
</p>

<div class="panel panel-default">
    <div class="panel-heading"><strong>{{ $t('watch.by_id') }}</strong> <span class="badge">{{ count($wById) }}</span>
        <small class="text-muted">{{ $t('watch.by_id_help') }}</small></div>
    <table class="table table-condensed table-striped librefdb-grid" data-grid="watch-id" style="margin-bottom: 0">
        <thead><tr><th data-col="mac">MAC</th><th data-col="nb">NetBox</th><th data-col="reason">{{ $t('watch.reason') }}</th>
            <th data-col="since">{{ $t('watch.since') }}</th><th data-col="until">{{ $t('watch.until') }}</th><th data-col="set">{{ $t('watch.settings') }}</th><th data-col="checked">{{ $t('netbox.watch_last') }}</th><th data-col="result">{{ $t('watch.result') }}</th></tr></thead>
        <tbody>
        @forelse($wById as $w)
            <tr><td style="white-space: nowrap">{!! $macLink($w->mac_address) !!}</td>
                <td>@if($w->url)<a href="{{ $w->url }}" target="_blank" rel="noopener">{{ $w->name }} <i class="fa fa-external-link"></i></a>@else{{ $w->name ?? $w->object.' #'.$w->object_id }}@endif
                    <br><small class="text-muted">{{ $w->object }} #{{ $w->object_id }}</small></td>
                <td>{{ $t('netbox.w_'.$w->reason) }}</td><td style="white-space: nowrap">{{ $hm($w->since) }}</td>
                <td style="white-space: nowrap">{{ $w->until ? $hm($w->until) : $t('watch.until_refresh') }}</td>
                <td>{!! $gear($w, 'id') !!}</td>
                <td style="white-space: nowrap">{{ $hm($w->checked_at) }}</td><td>{!! $res($w->result) !!}</td></tr>
        @empty
            <tr><td colspan="8" class="text-muted">{{ $t('watch.none') }}</td></tr>
        @endforelse
        </tbody>
    </table>
</div>

<div class="panel panel-default">
    <div class="panel-heading"><strong>{{ $t('watch.by_mac') }}</strong> <span class="badge">{{ count($wByMac) }}</span>
        <small class="text-muted">{{ $t('watch.by_mac_help') }}</small></div>
    <table class="table table-condensed table-striped librefdb-grid" data-grid="watch-mac" style="margin-bottom: 0">
        <thead><tr><th data-col="mac">MAC</th><th data-col="vendor">{{ $t('col.vendor') }}</th><th data-col="vlan">VLAN</th><th data-col="reason">{{ $t('watch.reason') }}</th>
            <th data-col="since">{{ $t('watch.since') }}</th><th data-col="until">{{ $t('watch.until') }}</th><th data-col="set">{{ $t('watch.settings') }}</th><th data-col="checked">{{ $t('netbox.watch_last') }}</th><th data-col="result">{{ $t('watch.result') }}</th></tr></thead>
        <tbody>
        @forelse($wByMac as $w)
            <tr><td style="white-space: nowrap">{!! $macLink($w->mac_address) !!}</td><td>{{ $w->vendor }}</td><td>{{ $w->vlan }}</td>
                <td>{{ $t('netbox.w_'.$w->reason) }}</td><td style="white-space: nowrap">{{ $hm($w->since) }}</td>
                <td style="white-space: nowrap">{{ $w->until ? $hm($w->until) : $t('watch.until_refresh') }}</td>
                <td>{!! $gear($w, 'mac') !!}</td>
                <td style="white-space: nowrap">{{ $hm($w->checked_at) }}</td><td>{!! $res($w->result) !!}</td></tr>
        @empty
            <tr><td colspan="9" class="text-muted">{{ $t('watch.none') }}</td></tr>
        @endforelse
        </tbody>
    </table>
</div>

@php
    $d = \Illuminate\Support\Carbon::parse($wDay);
    $dayLink = fn ($x) => url('plugin/librefdb-history').'?'.http_build_query(['tab' => 'watch', 'day' => $x->toDateString()]);
@endphp
<div class="panel panel-default">
    <div class="panel-heading">
        <form method="get" action="{{ url('plugin/librefdb-history') }}" class="form-inline" style="display: inline">
            <input type="hidden" name="tab" value="watch">
            <strong>{{ $t('watch.log') }}</strong>
            <a class="btn btn-default btn-xs" href="{{ $dayLink($d->copy()->subDay()) }}"><i class="fa fa-chevron-left"></i></a>
            <input type="date" max="{{ date('Y-m-d') }}" name="day" value="{{ $wDay }}" class="form-control input-sm" onchange="this.form.submit()" style="width: 150px">
            @if($d->lt(\Illuminate\Support\Carbon::today()))<a class="btn btn-default btn-xs" href="{{ $dayLink($d->copy()->addDay()) }}"><i class="fa fa-chevron-right"></i></a>@endif
            <span class="text-muted small">{{ $t('watch.checks', ['count' => count($wLog)]) }} · {{ count($wEvents) }} {{ $t('watch.rows') }}</span>
        </form>
    </div>
    <table class="table table-condensed table-striped librefdb-grid" data-grid="watch-events" style="margin-bottom: 0">
        <thead><tr><th data-col="at">{{ $t('watch.at') }}</th><th data-col="mac">MAC</th><th data-col="nb">NetBox</th><th data-col="kind">{{ $t('watch.kind') }}</th>
            <th data-col="result">{{ $t('watch.result') }}</th></tr></thead>
        <tbody>
        @forelse($wEvents as $e)
            <tr><td style="white-space: nowrap">{{ \Illuminate\Support\Carbon::parse($e->at)->format('H:i') }}</td>
                <td style="white-space: nowrap">{!! $macLink($e->mac_address) !!}</td>
                <td>{{ $e->name ?? '—' }}@if($e->object)<br><small class="text-muted">{{ $e->object }} #{{ $e->object_id }}</small>@endif</td>
                <td>{{ $e->kind === 'id' ? $t('watch.by_id_short') : $t('watch.by_mac_short') }}</td>
                <td>{!! $res($e->result) !!}@if($e->detail) <small class="text-muted">({{ $e->detail }})</small>@endif</td></tr>
        @empty
            <tr><td colspan="5" class="text-muted">{{ $t('watch.no_log') }}</td></tr>
        @endforelse
        </tbody>
    </table>
    @php $errs = array_filter($wLog, fn ($l) => $l->error); @endphp
    @if($errs)
        <div class="panel-body small text-danger">@foreach($errs as $l){{ \Illuminate\Support\Carbon::parse($l->at)->format('H:i') }} {{ $l->error }}<br>@endforeach</div>
    @endif
</div>
</div>
<script>
    document.addEventListener('click', function (ev) {
        var g = ev.target.closest('.librefdb-gear');
        if (!g) return;
        ev.preventDefault();
        var f = document.getElementById(g.dataset.target);
        f.style.display = f.style.display === 'none' ? '' : 'none';
    });
</script>
