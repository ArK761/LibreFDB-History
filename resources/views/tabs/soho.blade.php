{{-- Ports with an unknown small (SOHO) switch behind them: link up without MAC, several MACs at once, MultiPort watching --}}
@php
    $base = url('plugin/librefdb-history');
    $dt = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->format('d.m.Y H:i') : '';
    $mac = fn ($h) => strtoupper(implode(':', str_split($h, 2)));
    $speedLabel = fn ($bps) => $bps >= 1000000000 ? rtrim(rtrim(number_format($bps / 1000000000, 1, '.', ''), '0'), '.').' Gb' : ($bps / 1000000).' Mb';
    $okBtn = function ($kind, $dev, $pk) use ($base, $t, $isAdmin) {
        if (! $isAdmin) { return ''; }
        return '<form method="post" action="'.e($base).'?tab=soho" style="display: inline">'.csrf_field()
            .'<input type="hidden" name="action" value="soho_ok"><input type="hidden" name="kind" value="'.e($kind).'"><input type="hidden" name="dev" value="'.(int) $dev.'"><input type="hidden" name="pk" value="'.e($pk).'">'
            .'<button class="btn btn-default btn-xs" title="'.e($t('soho.ok_help')).'"><i class="fa fa-check"></i> '.e($t('soho.ok')).'</button></form>';
    };
    $longNomac = array_filter($sNomac, fn ($r) => $r->long);
@endphp
@if($sError)<div class="alert alert-danger">{{ $sError }}</div>@endif

@php
    $warnPorts = array_filter($sPorts, fn ($r) => count($r->new));
    $total = count($longNomac) + count($sMulti) + count($warnPorts);
@endphp
<style>
    .soho-tiles { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 10px; margin: 0 0 14px; }
    .soho-tile { border-radius: 6px; color: #fff; padding: 8px 12px; cursor: pointer; user-select: none; border: 2px solid transparent; }
    .soho-tile b { font-size: 24px; display: block; line-height: 1.1; } .soho-tile.on { border-color: #222; box-shadow: 0 0 0 2px rgba(0,0,0,.2); }
    .soho-all { background: #555; } .soho-n { background: #5bc0de; } .soho-m { background: #f0ad4e; } .soho-p { background: #337ab7; } .soho-w { background: #d9534f; }
    .soho-tog { cursor: pointer; color: #337ab7; white-space: nowrap; } .soho-tog i { width: 10px; }
    tr.soho-det > td { background: rgba(0,0,0,.03); padding: 6px 10px 6px 28px !important; }
</style>
<div class="soho-tiles" id="soho-tiles">
    <div class="soho-tile soho-all" data-f="all"><b>{{ $total }}</b>{{ $t('soho.attention') }}</div>
    <div class="soho-tile soho-n" data-f="nomac"><b>{{ count($longNomac) }}</b>{{ $t('soho.nomac_title') }}</div>
    <div class="soho-tile soho-m" data-f="multi"><b>{{ count($sMulti) }}</b>{{ $t('soho.multi_title') }}</div>
    <div class="soho-tile soho-p" data-f="ports"><b>{{ count($sPorts) }}</b>{{ $t('soho.ports_title') }}</div>
    <div class="soho-tile soho-w" data-f="warn"><b>{{ count($warnPorts) }}</b>{{ $t('soho.warnings') }}</div>
</div>

<div class="panel panel-default soho-sec" data-s="settings">
    <div class="panel-heading"><strong><i class="fa fa-cog"></i> {{ $t('soho.settings') }}</strong></div>
    <div class="panel-body">
        <form method="post" action="{{ $base }}?tab=soho" class="form-horizontal">
            @csrf <input type="hidden" name="action" value="soho_save">
            <div class="form-group">
                <label class="col-sm-3 control-label">{{ $t('soho.keyword') }}</label>
                <div class="col-sm-5"><input name="soho_keyword" value="{{ $settings['soho_keyword'] }}" class="form-control" placeholder="MultiPort" @disabled(! $isAdmin)>
                    <span class="help-block">{{ $t('soho.keyword_help') }}</span></div>
            </div>
            <div class="form-group">
                <label class="col-sm-3 control-label">{{ $t('soho.ignore') }}</label>
                <div class="col-sm-5"><textarea name="soho_ignore" rows="3" class="form-control" placeholder="UniFi&#10;WiFi" @disabled(! $isAdmin)>{{ $settings['soho_ignore'] }}</textarea>
                    <span class="help-block">{{ $t('soho.ignore_help') }}</span></div>
            </div>
            <div class="form-group">
                <label class="col-sm-3 control-label">{{ $t('soho.speeds') }}</label>
                <div class="col-sm-9" style="padding-top: 7px">
                    @foreach(\ArK761\LibreFdbHistory\Support\SohoDetect::SPEEDS as $sp)
                        <label style="font-weight: normal; margin-right: 12px"><input type="checkbox" name="soho_speeds[]" value="{{ $sp }}" @checked(in_array($sp, $sCfg['speeds'], true)) @disabled(! $isAdmin)> {{ $sp >= 1000 ? ($sp / 1000).' Gb' : $sp.' Mb' }}</label>
                    @endforeach
                    <span class="help-block">{{ $t('soho.speeds_help') }}</span>
                </div>
            </div>
            <div class="form-group">
                <label class="col-sm-3 control-label">{{ $t('soho.minutes') }}</label>
                <div class="col-sm-2"><input type="number" min="1" max="10080" name="soho_nomac_minutes" value="{{ $settings['soho_nomac_minutes'] }}" class="form-control" @disabled(! $isAdmin)></div>
                <label class="col-sm-2 control-label">{{ $t('soho.min_macs') }}</label>
                <div class="col-sm-1"><input type="number" min="2" max="50" name="soho_min_macs" value="{{ $settings['soho_min_macs'] }}" class="form-control" @disabled(! $isAdmin)></div>
                <label class="col-sm-1 control-label">{{ $t('soho.days') }}</label>
                <div class="col-sm-1"><input type="number" min="1" max="365" name="soho_days" value="{{ $settings['soho_days'] }}" class="form-control" @disabled(! $isAdmin)></div>
            </div>
            @if($isAdmin)<div class="form-group"><div class="col-sm-offset-3 col-sm-9"><button class="btn btn-primary btn-sm"><i class="fa fa-save"></i> {{ $t('settings.save') }}</button></div></div>@endif
        </form>
    </div>
</div>

<div class="panel panel-default soho-sec" data-s="nomac">
    <div class="panel-heading"><strong><i class="fa fa-plug"></i> {{ $t('soho.nomac_title') }}</strong> <span class="badge">{{ count($sNomac) }}</span>
        <small class="text-muted">{{ $t('soho.nomac_help', ['min' => $sCfg['minutes']]) }}</small></div>
    @if($sNomac)
        <table class="table table-condensed" style="margin: 0"><thead><tr><th>{{ $t('col.switch') }}</th><th>{{ $t('col.port') }}</th><th>{{ $t('soho.link') }}</th><th>{{ $t('soho.since') }}</th><th>{{ $t('soho.lasts') }}</th><th></th></tr></thead><tbody>
        @foreach($sNomac as $r)
            <tr @class(['danger' => $r->long])>
                <td>{{ $r->switch_name }}</td>
                <td>@if($r->librenms_port_id)<a href="{{ url('device/device='.$r->librenms_device_id.'/tab=port/port='.$r->librenms_port_id).'/' }}" target="_blank" rel="noopener"><b>{{ $r->port_name }}</b> <i class="fa fa-external-link"></i></a>@else<b>{{ $r->port_name }}</b>@endif
                    <small class="text-muted">{{ $r->alias }}</small></td>
                <td>{{ $speedLabel($r->speed) }}</td>
                <td>{{ $dt($r->since) }}</td>
                <td>@if($r->minutes >= 1440){{ intdiv($r->minutes, 1440) }} d @endif{{ intdiv($r->minutes % 1440, 60) }} h {{ $r->minutes % 60 }} min</td>
                <td class="text-right">{!! $okBtn('nomac', $r->librenms_device_id, $r->port_key) !!}</td>
            </tr>
        @endforeach
        </tbody></table>
    @else
        <div class="panel-body text-muted">{{ $t('soho.none') }}</div>
    @endif
</div>

<div class="panel panel-default soho-sec" data-s="multi">
    <div class="panel-heading"><strong><i class="fa fa-sitemap"></i> {{ $t('soho.multi_title') }}</strong> <span class="badge">{{ count($sMulti) }}</span>
        <small class="text-muted">{{ $t('soho.multi_help', ['n' => $sCfg['min_macs'], 'days' => $sCfg['days']]) }}</small></div>
    @if($sMulti)
        <table class="table table-condensed" style="margin: 0"><thead><tr><th>{{ $t('col.switch') }}</th><th>{{ $t('col.port') }}</th><th>{{ $t('soho.occasions') }}</th><th>{{ $t('soho.max') }}</th><th>{{ $t('soho.last') }}</th><th>MAC</th><th></th></tr></thead><tbody>
        @foreach($sMulti as $r)
            <tr>
                <td>{{ $r->switch_name }}</td>
                <td>@if($r->port_id)<a href="{{ url('device/device='.$r->librenms_device_id.'/tab=port/port='.$r->port_id).'/' }}" target="_blank" rel="noopener"><b>{{ $r->port_name }}</b> <i class="fa fa-external-link"></i></a>@else<b>{{ $r->port_name }}</b>@endif
                    <small class="text-muted">{{ $r->alias }}</small></td>
                <td>{{ $r->occasions }}×</td><td>{{ $r->max }}</td><td>{{ $dt($r->last) }}</td>
                <td><span class="soho-tog"><i class="fa fa-caret-right"></i> {{ count($r->macs) }} MAC</span></td>
                <td class="text-right">{!! $okBtn('multi', $r->librenms_device_id, $r->port_key) !!}</td>
            </tr>
            <tr class="soho-det" style="display: none"><td colspan="7">@foreach($r->macs as $m)<a href="{{ $base }}?tab=mac&mac={{ $m }}"><code>{{ $mac($m) }}</code></a> @endforeach</td></tr>
        @endforeach
        </tbody></table>
    @else
        <div class="panel-body text-muted">{{ $t('soho.none') }}</div>
    @endif
</div>

<div class="panel panel-default soho-sec" data-s="ports">
    <div class="panel-heading"><strong><i class="fa fa-eye"></i> {{ $t('soho.ports_title') }}</strong> <span class="badge">{{ count($sPorts) }}</span>
        <small class="text-muted">{{ $t('soho.ports_help') }}</small></div>
    @if($sPorts)
        <table class="table table-condensed" style="margin: 0"><thead><tr><th>{{ $t('col.switch') }}</th><th>{{ $t('col.port') }}</th><th>{{ $t('soho.watched_since') }}</th><th>{{ $t('soho.known') }}</th><th>{{ $t('soho.online_now') }}</th><th>{{ $t('soho.new_macs') }}</th><th></th></tr></thead><tbody>
        @foreach($sPorts as $r)
            <tr @class(['danger' => count($r->new)]) data-warn="{{ count($r->new) ? 1 : 0 }}">
                <td>{{ $r->switch_name }}</td>
                <td>@if($r->librenms_port_id)<a href="{{ url('device/device='.$r->librenms_device_id.'/tab=port/port='.$r->librenms_port_id).'/' }}" target="_blank" rel="noopener"><b>{{ $r->port_name }}</b> <i class="fa fa-external-link"></i></a>@else<b>{{ $r->port_name }}</b>@endif
                    <small class="text-muted">{{ $r->alias }}</small></td>
                <td>{{ $dt($r->since) }}</td><td>{{ $r->known }}</td><td>{{ $r->online }}</td>
                <td>@if($r->new)<span class="soho-tog"><i class="fa fa-caret-right"></i> <span class="label label-danger"><i class="fa fa-exclamation-triangle"></i> {{ count($r->new) }}</span> {{ $t('soho.new_macs') }}</span>@else<span class="text-muted">—</span>@endif</td>
                <td class="text-right">{!! $okBtn('multi', $r->librenms_device_id, $r->port_key) !!}</td>
            </tr>
            @if($r->new)<tr class="soho-det" style="display: none" data-warn="1"><td colspan="7">@foreach($r->new as $e)<div class="small"><a href="{{ $base }}?tab=mac&mac={{ $e->mac_address }}"><code>{{ $mac($e->mac_address) }}</code></a> {{ $e->vendor }} <span class="text-muted">{{ $dt($e->first_seen) }}</span></div>@endforeach</td></tr>@endif
        @endforeach
        </tbody></table>
    @else
        <div class="panel-body text-muted">{{ $sCfg['keyword'] === '' ? $t('soho.no_keyword') : $t('soho.none') }}</div>
    @endif
</div>

@if($sOk)
    <div class="panel panel-default">
        <div class="panel-heading"><strong><i class="fa fa-check"></i> {{ $t('soho.ok_title') }}</strong> <span class="badge">{{ count($sOk) }}</span></div>
        <table class="table table-condensed" style="margin: 0"><tbody>
        @foreach($sOk as $o)
            <tr><td>#{{ $o->librenms_device_id }} · {{ $o->port_key }}</td><td>{{ $o->kind === 'multi' ? $t('soho.multi_title') : $t('soho.nomac_title') }}</td><td>{{ $dt($o->created_at) }}</td>
                <td class="text-right">@if($isAdmin)<form method="post" action="{{ $base }}?tab=soho" style="display: inline">@csrf<input type="hidden" name="action" value="soho_unok"><input type="hidden" name="kind" value="{{ $o->kind }}"><input type="hidden" name="dev" value="{{ $o->librenms_device_id }}"><input type="hidden" name="pk" value="{{ $o->port_key }}"><button class="btn btn-default btn-xs">{{ $t('soho.unok') }}</button></form>@endif</td></tr>
        @endforeach
        </tbody></table>
    </div>
@endif

<script>
    (function () {
        document.addEventListener('click', function (ev) {
            var tog = ev.target.closest('.soho-tog');
            if (!tog) return;
            var tr = tog.closest('tr'), det = tr.nextElementSibling;
            if (!det || !det.classList.contains('soho-det')) return;
            var open = det.style.display === 'none';
            det.style.display = open ? '' : 'none';
            tog.querySelector('.fa-caret-right,.fa-caret-down').className = 'fa ' + (open ? 'fa-caret-down' : 'fa-caret-right');
        });
        var tiles = document.getElementById('soho-tiles'), cur = 'all';
        function apply() {
            document.querySelectorAll('.soho-sec').forEach(function (s) {
                var k = s.dataset.s;
                s.style.display = (cur === 'all' || cur === k || (cur === 'warn' && k === 'ports') || k === 'settings' && cur === 'all') ? '' : 'none';
            });
            document.querySelectorAll('#soho-tiles .soho-tile').forEach(function (t) { t.classList.toggle('on', t.dataset.f === cur && cur !== 'all'); });
            document.querySelectorAll('.soho-sec[data-s=ports] tr').forEach(function (tr) {
                if (tr.dataset.warn === undefined) return;
                tr.style.display = (cur === 'warn' && tr.dataset.warn !== '1') ? 'none' : (tr.classList.contains('soho-det') ? 'none' : '');
            });
        }
        if (tiles) tiles.addEventListener('click', function (ev) {
            var t = ev.target.closest('.soho-tile'); if (!t) return;
            cur = (cur === t.dataset.f) ? 'all' : t.dataset.f; apply();
        });
    })();
</script>
