@php($f = $filter)
<div class="panel panel-default">
    <div class="panel-body">
        <form method="get" action="{{ url('plugin/librefdb-history') }}" class="form-inline">
            <input type="hidden" name="tab" value="stats">
            <div class="form-group">
                <label>{{ $t('search.vlan_in') }}</label>
                <div class="input-group" style="display: inline-table; vertical-align: middle; width: 200px"><input name="vlan_in" value="{{ $f['vlan_in'] }}" class="form-control librefdb-suggest input-sm" placeholder="100, 200-210" data-suggest="vlan" autocomplete="off"><span class="input-group-btn"><button type="button" class="btn btn-default librefdb-open" tabindex="-1"><i class="fa fa-caret-down"></i></button></span></div>
            </div>
            <div class="form-group" style="margin-left: 10px">
                <label>{{ $t('search.vlan_out') }}</label>
                <div class="input-group" style="display: inline-table; vertical-align: middle; width: 200px"><input name="vlan_out" value="{{ $f['vlan_out'] }}" class="form-control librefdb-suggest input-sm" placeholder="1, 999" data-suggest="vlan" autocomplete="off"><span class="input-group-btn"><button type="button" class="btn btn-default librefdb-open" tabindex="-1"><i class="fa fa-caret-down"></i></button></span></div>
            </div>
            <div class="form-group" style="margin-left: 10px">
                <label>{{ $t('stats.period') }}</label>
                <select name="days" class="form-control input-sm">
                    @foreach([1, 7, 30, 90, 365, 0] as $d)
                        <option value="{{ $d }}" @selected($days === $d)>{{ $d === 0 ? $t('stats.all_time') : $t('stats.days', ['days' => $d]) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group" style="margin-left: 10px">
                <label><i class="fa fa-calendar"></i> {{ $t('stats.from') }}</label>
                <input type="date" name="date_from" value="{{ $dateFrom }}" class="form-control input-sm">
                <label>{{ $t('stats.to') }}</label>
                <input type="date" name="date_to" value="{{ $dateTo }}" class="form-control input-sm">
            </div>
            <button type="submit" class="btn btn-primary btn-sm" style="margin-left: 10px"><i class="fa fa-filter"></i> {{ $t('stats.apply') }}</button>
        </form>
    </div>
</div>

<div id="librefdb-results">
@if($dbError)
    <div class="alert alert-danger"><strong>DB:</strong> {{ $dbError }}</div>
@endif

<div class="row">
    <div class="col-md-5">
        <div class="panel panel-default">
            <div class="panel-heading"><i class="fa fa-sitemap"></i> {{ $t('stats.top_vlans') }}</div>
            <table class="table table-condensed table-striped" style="margin-bottom: 0">
                <thead><tr><th>VLAN</th><th class="text-right"><i class="fa fa-circle text-success"></i> MAC</th><th class="text-right">{{ $t('stats.switches') }}</th><th style="width: 35%"></th></tr></thead>
                <tbody>
                @php($max = max(1, (int) ($vlans->max('macs') ?? 1)))
                @forelse($vlans as $v)
                    <tr>
                        <td>
                            <a href="{{ url('plugin/librefdb-history') }}?{{ http_build_query(['tab' => 'search', 'vlan_in' => $v->vlan, 'state' => 'online']) }}">{{ $v->vlan ?: '—' }}</a>
                            @if($v->vlan_name)<small class="text-muted">{{ $v->vlan_name }}</small>@endif
                        </td>
                        <td class="text-right"><strong>{{ number_format($v->macs, 0, ',', ' ') }}</strong></td>
                        <td class="text-right">
                            <a href="#" class="librefdb-toggle" data-target="librefdb-vsw-{{ $loop->index }}" title="{{ $t('stats.show_switches') }}">
                                <i class="fa fa-caret-right fa-fw"></i>{{ $v->switches }}
                            </a>
                        </td>
                        <td><div class="progress" style="margin: 2px 0 0; height: 12px"><div class="progress-bar progress-bar-success" style="width: {{ round($v->macs / $max * 100) }}%"></div></div></td>
                    </tr>
                    <tr id="librefdb-vsw-{{ $loop->index }}" style="display: none">
                        <td colspan="4" style="background: rgba(0,0,0,.03); padding: 4px 8px 8px 24px">
                            <table class="table table-condensed" style="margin: 0; background: transparent">
                                @foreach($vlanSwitches[$v->vlan] ?? [] as $sw)
                                    <tr>
                                        <td><a href="{{ url('plugin/librefdb-history') }}?{{ http_build_query(['tab' => 'search', 'vlan_in' => $v->vlan, 'switch' => $sw->name, 'state' => 'online']) }}"><i class="fa fa-server fa-fw text-muted"></i> {{ $sw->name }}</a></td>
                                        <td class="text-right" style="width: 90px"><strong>{{ number_format($sw->macs, 0, ',', ' ') }}</strong> MAC</td>
                                    </tr>
                                @endforeach
                            </table>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="text-muted">—</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="col-md-7">
        <div class="panel panel-default">
            <div class="panel-heading"><i class="fa fa-exchange"></i> {{ $t('stats.movers') }} <small class="text-muted">{{ $t('stats.movers_help') }}
                · @if($dateFrom || $dateTo){{ $dateFrom ? \Illuminate\Support\Carbon::parse($dateFrom)->format('d.m.Y') : '…' }} – {{ $dateTo ? \Illuminate\Support\Carbon::parse($dateTo)->format('d.m.Y') : '…' }}@else{{ $days === 0 ? $t('stats.all_time') : $t('stats.days', ['days' => $days]) }}@endif
            </small></div>
            <table class="table table-condensed table-striped" style="margin-bottom: 0">
                <thead><tr><th></th><th>MAC</th><th>{{ $t('col.vendor') }}</th><th class="text-right">{{ $t('stats.locations') }}</th><th class="text-right">{{ $t('stats.switches') }}</th><th class="text-right">VLAN</th><th>{{ $t('col.last_seen') }}</th></tr></thead>
                <tbody>
                @forelse($movers as $m)
                    <tr>
                        <td><i class="fa fa-circle {{ $m->online ? 'text-success' : 'text-danger' }}"></i></td>
                        <td><a href="{{ url('plugin/librefdb-history') }}?tab=search&mac={{ $m->mac_address }}"><code>{{ implode(':', str_split($m->mac_address, 2)) }}</code></a></td>
                        <td>{{ $m->vendor }}</td>
                        <td class="text-right"><strong>{{ $m->locations }}</strong></td>
                        <td class="text-right">{{ $m->switches }}</td>
                        <td class="text-right">{{ $m->vlans }}</td>
                        <td>{{ \Illuminate\Support\Carbon::parse($m->last_seen)->format('d.m.Y H:i') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-muted">—</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
</div>

<script>
    // expand / collapse switch list of a VLAN (delegated: keeps working after the live refresh)
    document.addEventListener('click', function (ev) {
        var a = ev.target.closest('.librefdb-toggle');
        if (!a) return;
        ev.preventDefault();
        var row = document.getElementById(a.dataset.target), icon = a.querySelector('i');
        var open = row.style.display === 'none';
        row.style.display = open ? '' : 'none';
        icon.className = 'fa fa-fw ' + (open ? 'fa-caret-down' : 'fa-caret-right');
    });
</script>

@include('librefdb-history::partials.suggest')
