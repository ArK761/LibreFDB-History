{{-- Rankings (top N) for the chosen period; controls apply immediately --}}
@php
    $keep = array_diff_key(request()->query(), ['rank' => 1, 'top' => 1, 'gap' => 1, 'moves' => 1]);
    $macCell = function ($r) {
        $m = strtoupper(implode(':', str_split($r['mac'], 2)));
        return '<a href="'.e(url('plugin/librefdb-history').'?tab=mac&mac='.$r['mac']).'"><code>'.e($m).'</code></a> '
            .'<a href="#" class="librefdb-copy" data-copy="'.e($m).'" title="copy"><i class="fa fa-clipboard"></i></a>';
    };
    $dot = fn ($on) => '<i class="fa fa-circle '.($on ? 'text-success' : 'text-danger').'"></i>';
    $cols = [
        'movers' => ['moves' => $t('rank.c_moves'), 'switches' => $t('stats.switches'), 'last_move' => $t('rank.c_last_move')],
        'always_on' => ['on_text' => $t('rank.c_online_time'), 'pct' => '% online'],
        'flappers' => ['drops' => $t('rank.c_drops'), 'off_avg_text' => $t('rank.c_off_avg'), 'pct' => '% online'],
        'most_online' => ['pct' => '% online', 'on_text' => $t('rank.c_online_time'), 'drops' => $t('rank.c_drops')],
        'least_online' => ['pct' => '% online', 'on_text' => $t('rank.c_online_time'), 'drops' => $t('rank.c_drops')],
        'most_vlans' => ['vlans' => 'VLAN', 'vlan_list' => $t('rank.c_vlan_list')],
        'busy_ports' => ['macs' => 'MAC', 'online' => 'online', 'vlans' => 'VLAN'],
        'busy_switches' => ['new_macs' => $t('rank.c_new_macs'), 'macs' => 'MAC', 'online' => 'online', 'drops' => $t('rank.c_drops')],
        'gone' => ['last_seen' => $t('col.last_seen'), 'places' => $t('rank.c_places')],
    ][$rank] ?? [];
    $isMac = ! in_array($rank, ['busy_ports', 'busy_switches'], true);
@endphp
<div class="panel panel-default">
    <div class="panel-heading"><i class="fa fa-trophy"></i> {{ $t('rank.title') }}
        @if($rankFrom)<small class="text-muted">· {{ $rankFrom }} – {{ $rankTo }}</small>@endif</div>
    <div class="panel-body" style="padding-bottom: 0">
        <form method="get" action="{{ url('plugin/librefdb-history') }}" id="librefdb-rank-form">
            @foreach($keep as $k => $v)
                @if(is_string($v))<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif
            @endforeach
            <div class="row">
                <div class="col-sm-4 form-group">
                    <label>{{ $t('rank.choose') }}</label>
                    <select name="rank" class="form-control librefdb-rank-auto">
                        @foreach(\ArK761\LibreFdbHistory\Http\Controllers\HistoryController::RANKS as $r)
                            <option value="{{ $r }}" @selected($rank === $r)>{{ $t('rank.r_'.$r) }}</option>
                        @endforeach
                    </select>
                    <span class="help-block small" style="margin-bottom: 0">{{ $t('rank.h_'.$rank) }}</span>
                </div>
                <div class="col-sm-3 form-group">
                    <label>{{ $t('rank.top') }}</label><br>
                    <div class="btn-group">
                        @foreach([10, 20, 50, 100] as $n)
                            <button type="submit" name="top" value="{{ $n }}" class="btn btn-sm {{ $top === $n ? 'btn-primary' : 'btn-default' }}">Top {{ $n }}</button>
                        @endforeach
                    </div>
                    <input type="hidden" name="top" value="{{ $top }}" disabled>
                </div>
                @if($rank === 'movers')
                    <div class="col-sm-2 form-group">
                        <label>{{ $t('rank.moves') }}</label>
                        <select name="moves" class="form-control librefdb-rank-auto">
                            <option value="all" @selected($moves === 'all')>{{ $t('rank.moves_all') }}</option>
                            <option value="sw" @selected($moves === 'sw')>{{ $t('rank.moves_sw') }}</option>
                        </select>
                    </div>
                @endif
                @if(in_array($rank, ['always_on', 'flappers', 'most_online', 'least_online', 'busy_switches'], true))
                    <div class="col-sm-3 form-group">
                        <label>{{ $t('rank.gap') }}</label>
                        <div class="input-group" style="max-width: 200px">
                            <input type="number" name="gap" min="0" max="1440" value="{{ $gap }}" class="form-control librefdb-rank-auto">
                            <span class="input-group-addon">min</span>
                        </div>
                    </div>
                @endif
            </div>
            <input type="hidden" name="top" value="{{ $top }}">
        </form>
    </div>
    <table class="table table-condensed table-striped librefdb-grid" data-grid="stats-rank-{{ $rank }}" style="margin-bottom: 0">
        <thead><tr>
            <th data-col="n">#</th>
            @if($isMac)
                <th data-col="state"></th><th data-col="mac">MAC</th><th data-col="vendor">{{ $t('col.vendor') }}</th>
                @if($netboxOn ?? false)<th data-col="nb">NetBox</th>@endif
            @else
                <th data-col="switch">{{ $t('col.switch') }}</th>
                @if($rank === 'busy_ports')<th data-col="port">{{ $t('col.port') }}</th>@endif
            @endif
            @foreach($cols as $k => $label)<th data-col="{{ $k }}" class="text-right">{{ $label }}</th>@endforeach
        </tr></thead>
        <tbody>
        @forelse($rankRows as $i => $r)
            <tr>
                <td class="text-muted">{{ $i + 1 }}</td>
                @if($isMac)
                    <td>{!! $dot($r['online'] ?? 0) !!}</td>
                    <td style="white-space: nowrap">{!! $macCell($r) !!}</td>
                    <td>{{ $r['vendor'] ?? '' }}</td>
                    @if($netboxOn ?? false)<td>{{ $r['nb'] ?? '—' }}</td>@endif
                @else
                    <td><a href="{{ url('device/device='.$r['device_id']) }}/" target="_blank">{{ $r['switch'] }}</a></td>
                    @if($rank === 'busy_ports')
                        <td>@if($r['port_id'])<a href="{{ url('device/device='.$r['device_id'].'/tab=port/port='.$r['port_id']) }}/" target="_blank">{{ $r['port'] }}</a>@else{{ $r['port'] }}@endif
                            @if($r['alias'])<br><small class="text-muted">{{ $r['alias'] }}</small>@endif</td>
                    @endif
                @endif
                @foreach($cols as $k => $label)
                    <td class="text-right" style="white-space: nowrap">
                        @if(in_array($k, ['last_move', 'last_seen'], true)){{ \Illuminate\Support\Carbon::parse($r[$k])->format('d.m.Y H:i') }}
                        @elseif($k === 'pct'){{ $r[$k] }} %
                        @else{{ $r[$k] ?? '' }}@endif
                    </td>
                @endforeach
            </tr>
        @empty
            <tr><td colspan="9" class="text-muted">{{ $t('rank.empty') }}</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
<script>
    document.querySelectorAll('.librefdb-rank-auto').forEach(function (el) {
        el.addEventListener('change', function () { el.form.submit(); });
    });
</script>
