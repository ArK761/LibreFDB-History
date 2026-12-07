@php
    $f = $filter;
    $base = ['tab' => 'stats'] + array_filter([
        'vlan_in' => $f['vlan_in'], 'vlan_out' => $f['vlan_out'], 'switch' => $f['switch'],
        'vlan_in_not' => $f['vlan_in_not'] ?? '', 'switch_not' => $f['switch_not'] ?? '',
        'date_from' => $dateFrom, 'date_to' => $dateTo,
    ]);
    $periodLabel = fn ($p) => match ($p) { 'all' => $t('stats.all_time'), 'now' => $t('stats.now'), '1' => '24 h',
        'this_week' => $t('stats.this_week'), 'last_week' => $t('stats.last_week'), 'this_month' => $t('stats.this_month'), 'last_month' => $t('stats.last_month'),
        default => $t('stats.days', ['days' => $p]) };
    $searchLink = fn (array $q) => url('plugin/librefdb-history').'?'.http_build_query(['tab' => 'search'] + array_filter($q));
@endphp

<div class="panel panel-default">
    <div class="panel-body">
        <form method="get" action="{{ url('plugin/librefdb-history') }}">
            <input type="hidden" name="tab" value="stats">
            <input type="hidden" name="period" value="{{ $period }}">
            <div class="row">
                <div class="col-sm-3 form-group">
                    <label>{{ $t('col.switch') }}</label>
                    <div class="input-group"><span class="input-group-addon" title="{{ $t('search.not_tip') }}" style="padding: 0 6px"><label style="margin: 0; font-weight: normal; cursor: pointer"><input type="checkbox" name="switch_not" value="1" @checked(($f['switch_not'] ?? '') === '1') style="vertical-align: middle"> &ne;</label></span><input name="switch" value="{{ $f['switch'] }}" class="form-control librefdb-suggest" data-suggest="switch" autocomplete="off" placeholder="RA_PAV01*"><span class="input-group-btn"><button type="button" class="btn btn-default librefdb-open" tabindex="-1"><i class="fa fa-caret-down"></i></button></span></div>
                </div>
                <div class="col-sm-3 form-group">
                    <label>{{ $t('search.vlan_in') }}</label>
                    <div class="input-group"><span class="input-group-addon" title="{{ $t('search.not_tip') }}" style="padding: 0 6px"><label style="margin: 0; font-weight: normal; cursor: pointer"><input type="checkbox" name="vlan_in_not" value="1" @checked(($f['vlan_in_not'] ?? '') === '1') style="vertical-align: middle"> &ne;</label></span><input name="vlan_in" value="{{ $f['vlan_in'] }}" class="form-control librefdb-suggest" data-suggest="vlan" autocomplete="off" placeholder="422, 900"><span class="input-group-btn"><button type="button" class="btn btn-default librefdb-open" tabindex="-1"><i class="fa fa-caret-down"></i></button></span></div>
                </div>
                <div class="col-sm-2 form-group">
                    <label>{{ $t('search.vlan_out') }}</label>
                    <div class="input-group"><input name="vlan_out" value="{{ $f['vlan_out'] }}" class="form-control librefdb-suggest" data-suggest="vlan" autocomplete="off" placeholder="1"><span class="input-group-btn"><button type="button" class="btn btn-default librefdb-open" tabindex="-1"><i class="fa fa-caret-down"></i></button></span></div>
                </div>
                <div class="col-sm-4 form-group">
                    <label><i class="fa fa-calendar"></i> {{ $t('stats.period') }} / {{ $t('stats.from') }} – {{ $t('stats.to') }}</label>
                    <div style="display: flex; gap: 4px">
                        <select class="form-control librefdb-period" style="flex: 1.3" onchange="window.location = this.value">
                            @if($dateFrom || $dateTo)<option selected>📅 {{ $t('stats.calendar') }}</option>@endif
                            @foreach(\ArK761\LibreFdbHistory\Http\Controllers\HistoryController::STATS_PERIODS as $p)
                                @if($p === 'this_week')<option disabled>── {{ $t('stats.calendar') }} ──</option>@endif
                                <option value="{{ url('plugin/librefdb-history') }}?{{ http_build_query(array_diff_key($base, ['date_from' => 1, 'date_to' => 1]) + ['period' => $p]) }}"
                                        @selected(! $dateFrom && ! $dateTo && $period === $p)>{{ $periodLabel($p) }}</option>
                            @endforeach
                        </select>
                        {{-- show the dates of the chosen period; sent only when the user changes them --}}
                        <input type="date" max="{{ date('Y-m-d') }}" name="date_from" value="{{ $showFrom }}" data-orig="{{ $dateFrom ? '' : $showFrom }}" class="form-control librefdb-date" style="flex: 1">
                        <input type="date" max="{{ date('Y-m-d') }}" name="date_to" value="{{ $showTo }}" data-orig="{{ $dateTo ? '' : $showTo }}" class="form-control librefdb-date" style="flex: 1">
                    </div>
                </div>
            </div>
            <button type="submit" class="btn btn-primary btn-sm"><i class="fa fa-filter"></i> {{ $t('stats.apply') }}</button>
            <a href="{{ url('plugin/librefdb-history') }}?tab=stats" class="btn btn-default btn-sm">{{ $t('search.reset') }}</a>

        </form>
    </div>
</div>

<div id="librefdb-results">
@if($dbError)
    <div class="alert alert-danger"><strong>DB:</strong> {{ $dbError }}</div>
@endif

<p>
    <strong>{{ $dateFrom || $dateTo ? ($dateFrom ? \Illuminate\Support\Carbon::parse($dateFrom)->format('d.m.Y') : '…').' – '.($dateTo ? \Illuminate\Support\Carbon::parse($dateTo)->format('d.m.Y') : '…') : $periodLabel($period) }}</strong>
    @if($rangeText ?? null)<span class="text-muted">({{ $rangeText }})</span>@endif
    @if($totals)
        &nbsp;·&nbsp; MAC: <strong>{{ number_format($totals->macs, 0, ',', ' ') }}</strong>
        &nbsp;<span title="{{ $tipOn }}" style="cursor: help"><i class="fa fa-circle text-success"></i> {{ number_format($totals->online, 0, ',', ' ') }}
</span>
        &nbsp;<span title="{{ $tipOff }}" style="cursor: help"><i class="fa fa-circle text-danger"></i> {{ number_format($totals->macs - $totals->online, 0, ',', ' ') }}</span>
        &nbsp;·&nbsp; VLAN: {{ $totals->vlans }} &nbsp;·&nbsp; {{ $t('stats.switches') }}: {{ $totals->switches }}
    @endif
</p>

@include('librefdb-history::partials.rankings')

<div class="row">
    <div class="col-md-6">
        <div class="panel panel-default">
            <div class="panel-heading"><i class="fa fa-sitemap"></i> {{ $t('stats.top_vlans') }}</div>
            <table class="table table-condensed table-striped librefdb-grid" data-grid="stats-vlans" style="margin-bottom: 0">
                <thead><tr>
                    <th data-col="vlan">VLAN</th>
                    <th data-col="macs" class="text-right">MAC</th>
                    <th data-col="online" class="text-right" title="{{ $tipOn }}"><i class="fa fa-circle text-success"></i></th>
                    <th data-col="offline" class="text-right" title="{{ $tipOff }}"><i class="fa fa-circle text-danger"></i></th>
                    <th data-col="switches" class="text-right">{{ $t('stats.switches') }}</th>
                    <th data-col="bar" data-nosort="1" style="width: 25%"></th>
                </tr></thead>
                <tbody>
                @php $max = max(1, (int) ($vlans->max('macs') ?? 1)); @endphp
                @forelse($vlans as $v)
                    <tr>
                        <td>
                            <a href="{{ $searchLink(['vlan_in' => $v->vlan, 'switch' => $f['switch']]) }}">{{ $v->vlan ?: '—' }}</a>
                            @if(! empty($v->vlan_url))<a href="{{ $v->vlan_url }}" target="_blank" rel="noopener"><small>{{ $v->vlan_name }}</small></a>
                            @elseif($v->vlan_name)<small class="text-muted">{{ $v->vlan_name }}</small>@endif
                            @if(! empty($v->vlan_group))<small class="text-muted">· {{ $v->vlan_group }}</small>@endif
                        </td>
                        <td class="text-right"><strong>{{ number_format($v->macs, 0, ',', ' ') }}</strong></td>
                        <td class="text-right"><a class="text-success" title="{{ $tipOn }}" href="{{ $searchLink(['vlan_in' => $v->vlan, 'switch' => $f['switch'], 'state' => 'online']) }}">{{ number_format($v->online, 0, ',', ' ') }}</a></td>
                        <td class="text-right"><a class="text-danger" title="{{ $tipOff }}" href="{{ $searchLink(['vlan_in' => $v->vlan, 'switch' => $f['switch'], 'state' => 'offline']) }}">{{ number_format($v->macs - $v->online, 0, ',', ' ') }}</a></td>
                        <td class="text-right">
                            <a href="#" class="librefdb-toggle" data-target="librefdb-vsw-{{ $loop->index }}" title="{{ $t('stats.show_switches') }}">
                                <i class="fa fa-caret-right fa-fw"></i>{{ $v->switches }}
                            </a>
                        </td>
                        <td><div class="progress" style="margin: 2px 0 0; height: 12px">
                            <div class="progress-bar progress-bar-success" title="{{ $tipOn }}" style="width: {{ round($v->online / $max * 100) }}%"></div>
                            <div class="progress-bar progress-bar-danger" title="{{ $tipOff }}" style="width: {{ round(($v->macs - $v->online) / $max * 100) }}%"></div>
                        </div></td>
                    </tr>
                    <tr id="librefdb-vsw-{{ $loop->index }}" class="librefdb-sub" style="display: none">
                        <td colspan="6" style="background: rgba(0,0,0,.03); padding: 4px 8px 8px 24px">
                            <table class="table table-condensed" style="margin: 0; background: transparent">
                                @foreach($vlanSwitches[$v->vlan] ?? [] as $sw)
                                    <tr>
                                        <td><a href="{{ url('plugin/librefdb-history') }}?{{ http_build_query(array_diff_key($base, ['switch' => 1]) + ['period' => $period, 'switch' => $sw->name]) }}" title="{{ $t('stats.drill') }}"><i class="fa fa-server fa-fw text-muted"></i> {{ $sw->name }}</a></td>
                                        <td class="text-right" style="width: 70px"><a href="{{ $searchLink(['vlan_in' => $v->vlan, 'switch' => $sw->name]) }}"><strong>{{ number_format($sw->macs, 0, ',', ' ') }}</strong></a></td>
                                        <td class="text-right" style="width: 60px"><a class="text-success" title="{{ $tipOn }}" href="{{ $searchLink(['vlan_in' => $v->vlan, 'switch' => $sw->name, 'state' => 'online']) }}"><i class="fa fa-circle"></i> {{ $sw->online }}</a></td>
                                        <td class="text-right" style="width: 60px"><a class="text-danger" title="{{ $tipOff }}" href="{{ $searchLink(['vlan_in' => $v->vlan, 'switch' => $sw->name, 'state' => 'offline']) }}"><i class="fa fa-circle"></i> {{ $sw->macs - $sw->online }}</a></td>
                                    </tr>
                                @endforeach
                            </table>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-muted">—</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="col-md-6">
        <div class="panel panel-default">
            <div class="panel-heading"><i class="fa fa-exchange"></i> {{ $t('stats.movers') }} <small class="text-muted">{{ $t('stats.movers_help') }}@if($period === 'now' && ! $dateFrom && ! $dateTo) · 24 h @endif</small></div>
            <table class="table table-condensed table-striped librefdb-grid" data-grid="stats-movers" style="margin-bottom: 0">
                <thead><tr><th data-col="state"></th><th data-col="mac">MAC</th><th data-col="vendor">{{ $t('col.vendor') }}</th><th data-col="locations" class="text-right">{{ $t('stats.locations') }}</th><th data-col="switches" class="text-right">{{ $t('stats.switches') }}</th><th data-col="vlans" class="text-right">VLAN</th><th data-col="last">{{ $t('col.last_seen') }}</th></tr></thead>
                <tbody>
                @forelse($movers as $m)
                    <tr>
                        <td title="{{ $m->online ? $tipOn : $tipOff }}" style="cursor: help"><i class="fa fa-circle {{ $m->online ? 'text-success' : 'text-danger' }}"></i></td>
                        <td><a href="{{ $searchLink(['mac' => $m->mac_address]) }}"><code>{{ strtoupper(implode(':', str_split($m->mac_address, 2))) }}</code></a>
                            <a href="#" class="librefdb-copy" data-copy="{{ strtoupper(implode(':', str_split($m->mac_address, 2))) }}" title="{{ $t('log.copy') }}"><i class="fa fa-clipboard"></i></a></td>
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
    // calendar shows the period dates; they are sent only when changed by the user (otherwise the period stays)
    document.addEventListener('submit', function (ev) {
        if (!ev.target.querySelectorAll) return;
        var dates = Array.prototype.slice.call(ev.target.querySelectorAll('input.librefdb-date'));
        var changed = dates.some(function (i) { return i.dataset.orig === '' || i.value !== i.dataset.orig; });
        if (!changed) dates.forEach(function (i) { i.disabled = true; }); // one date changed = both are sent
    });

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
