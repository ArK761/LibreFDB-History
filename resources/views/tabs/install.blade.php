{{-- Installation ports: marked ports, every completely new MAC must show up elsewhere and in NetBox within the deadline --}}
@php
    $base = url('plugin/librefdb-history').'?tab=install';
    $r = $iRange;
    $ndToday = $iNewDay === date('Y-m-d');
    $ndPrev = \Illuminate\Support\Carbon::parse($iNewDay)->subDay()->toDateString();
    $ndNext = \Illuminate\Support\Carbon::parse($iNewDay)->addDay()->toDateString();
    $link = fn (array $q) => $base.'&'.http_build_query($q);
    $selQ = fn (array $q = []) => $link(array_merge(['nd' => $iNewDay, 'p' => $iSel, 'per' => $r['per'], 'd' => $r['d']] + ($r['per'] === 'custom' ? ['from' => $r['from'], 'to' => $r['to']] : []), $q));
    $stLabel = ['red' => $t('install.s_red'), 'late' => $t('install.s_late'), 'wait' => $t('install.s_wait'), 'done' => $t('install.s_done')];
    $macFmt = fn ($h) => strtoupper(implode(':', str_split($h, 2)));
    $dt = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->format('d.m.Y H:i') : '';
@endphp
<style>
    .ip-cards { display: grid; grid-template-columns: repeat(auto-fill, minmax(330px, 1fr)); gap: 12px; margin-bottom: 18px; }
    .ip-card { border: 1px solid rgba(0,0,0,.12); border-radius: 8px; padding: 12px 14px; background: rgba(255,255,255,.6); position: relative; transition: box-shadow .15s; }
    .ip-card:hover { box-shadow: 0 3px 12px rgba(0,0,0,.12); }
    .ip-card.off { opacity: .75; background: rgba(0,0,0,.03); }
    .ip-card.sel { border-color: #337ab7; box-shadow: 0 0 0 2px rgba(51,122,183,.25); }
    .ip-card h4 { margin: 0 0 2px; font-size: 15px; }
    .ip-card .alias { color: #888; font-size: 12px; min-height: 16px; }
    .ip-chips { margin: 8px 0 4px; display: flex; gap: 6px; flex-wrap: wrap; }
    .ip-chip { border-radius: 12px; padding: 1px 9px; font-size: 12px; font-weight: 600; color: #fff; }
    .ip-red { background: #d9534f; } .ip-late { background: #f0ad4e; } .ip-wait { background: #5bc0de; } .ip-done { background: #5cb85c; }
    .ip-svc { background: #8e6bb5; } .ip-info { background: #7a8a99; }
    .ip-tree { list-style: none; margin: 0; padding: 0 0 0 4px; } .ip-tree ul { list-style: none; margin: 0; padding-left: 22px; border-left: 1px dashed rgba(0,0,0,.25); }
    .ip-tree li { padding: 3px 0; } .ip-tree .leaf { padding-left: 6px; }
    .ip-filter { display: flex; flex-wrap: wrap; gap: 14px; align-items: center; padding: 8px 14px; border-bottom: 1px solid rgba(0,0,0,.08); font-size: 12px; }
    .ip-newbar { margin-left: 8px; padding: 2px 10px; border-radius: 12px; background: rgba(0,0,0,.08); color: #888; font-weight: 600; } .ip-newbar.has { background: #d9534f; color: #fff; }
    .ip-card.hasnew { border: 2px solid #d9534f; box-shadow: 0 0 0 3px rgba(217,83,79,.2); } .ip-newchip { background: #d9534f; color: #fff; font-weight: 700; display: inline-block; margin: 6px 0 0; }
    .ip-chips4 { display: grid !important; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 4px !important; }
    .ip-chips4 .ip-chip { padding: 1px 6px; font-size: 11px; text-align: center; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; min-width: 0; }
    .ip-card { min-width: 0; overflow: hidden; } .ip-cards { grid-template-columns: repeat(2, minmax(0, 1fr)) !important; } @media (max-width: 760px) { .ip-cards { grid-template-columns: minmax(0, 1fr) !important; } }
    .ip-svc-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; } @media (max-width: 900px) { .ip-svc-grid { grid-template-columns: minmax(0, 1fr); } }
    .ip-svc-frame { border: 2px solid #8e44ad; border-radius: 8px; background: rgba(142,68,173,.04); overflow: hidden; min-width: 0; }
    .ip-svc-head { padding: 6px 10px; background: rgba(142,68,173,.14); border-bottom: 1px solid rgba(142,68,173,.3); word-break: break-word; }
    .ip-svc-step { padding: 6px 10px; word-break: break-word; } .ip-svc-arrow { padding: 0 10px; color: #8e44ad; line-height: 1; }
    .ip-svc-back { background: rgba(92,184,92,.15); color: #2e7d32; } .ip-svc-off { background: rgba(0,0,0,.05); }
    .ip-card h4 { padding-right: 120px; }
    .ip-chip.zero { background: rgba(0,0,0,.08); color: #999; }
    .ip-spark { display: flex; align-items: flex-end; gap: 2px; height: 28px; margin-top: 6px; }
    .ip-spark span { flex: 1; background: #337ab7; opacity: .75; border-radius: 1px; min-height: 1px; }
    .ip-meta { font-size: 11px; color: #999; margin-top: 4px; }
    .ip-sum { display: grid; grid-template-columns: repeat(5, 1fr); gap: 10px; margin: 10px 0 14px; }
    .ip-sum div { border-radius: 8px; padding: 10px 12px; color: #fff; }
    .ip-sum b { display: block; font-size: 26px; line-height: 1.1; }
    .ip-sum .all { background: #555; }
    .ip-chart { display: flex; align-items: flex-end; gap: 2px; height: 110px; border-bottom: 1px solid rgba(0,0,0,.15); padding: 0 2px; margin-bottom: 4px; }
    .ip-chart .col { flex: 1; display: flex; flex-direction: column-reverse; min-width: 3px; cursor: help; }
    .ip-chart .col i { display: block; }
    .ip-life { display: flex; align-items: center; gap: 4px; font-size: 11px; white-space: nowrap; }
    .ip-step { border-radius: 10px; padding: 1px 7px; background: rgba(0,0,0,.07); color: #999; }
    .ip-step.ok { background: #dff0d8; color: #3c763d; } .ip-step.bad { background: #f2dede; color: #a94442; }
    .ip-line { width: 12px; height: 2px; background: rgba(0,0,0,.15); }
    .ip-setup { flex: 1.4; min-width: 520px; border: 1px solid rgba(0,0,0,.1); border-radius: 8px; padding: 8px 14px; }
    .ip-setup h5 { margin: 0 0 6px; font-weight: bold; }
    .ip-explain { font-size: 12px; background: rgba(91,192,222,.12); border-radius: 6px; padding: 6px 8px; margin-bottom: 8px; }
    .ip-opt { margin-top: 8px; } .ip-opt label { display: block; margin-bottom: 3px; font-size: 13px; }
    .ip-seg { display: inline-flex; border: 1px solid #337ab7; border-radius: 6px; overflow: hidden; }
    .ip-seg label { margin: 0 !important; padding: 3px 12px; font-size: 12px; cursor: pointer; font-weight: normal; color: #337ab7; display: inline-block !important; }
    .ip-seg label + label { border-left: 1px solid #337ab7; }
    .ip-seg label.on { background: #337ab7; color: #fff; }
    .ip-seg input { display: none; }
    .ip-desc { font-size: 12px; color: #777; }
    .ip-row { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; padding: 5px 0; }
    .ip-row + .ip-row { border-top: 1px dashed rgba(0,0,0,.1); }
    .ip-lab { width: 230px; font-size: 13px; }

    @media (max-width: 700px) { .ip-sum { grid-template-columns: repeat(2, 1fr); } }
</style>

@if($status === 'install_marked')<div class="alert alert-success">{{ $t('install.marked') }}</div>@endif
@if($status === 'install_unmarked')<div class="alert alert-info">{{ $t('install.unmarked') }}</div>@endif
@if($iError)<div class="alert alert-danger">{{ $t($iError) }}</div>@endif
@if($dbError)<div class="alert alert-danger">{{ $dbError }}</div>@endif

{{-- mark a port + deadline --}}
@if($isAdmin)
    <div class="panel panel-default">
        <div class="panel-body" style="display: flex; flex-wrap: wrap; gap: 24px; align-items: flex-start">
            <div style="flex: 1; min-width: 340px; max-width: 560px">
                <h5 style="margin: 0 0 6px; font-weight: bold"><i class="fa fa-plus-circle"></i> {{ $t('install.add_title') }}</h5>
                <div class="small text-muted" style="margin-bottom: 8px">{{ $t('install.pick_switch') }}</div>
                <div class="input-group" style="width: 100%; max-width: 460px"><input id="ip-switch" class="form-control librefdb-suggest" data-suggest="switch" autocomplete="off" placeholder="RA_PAV02-SW01"><span class="input-group-btn"><button type="button" class="btn btn-default librefdb-open" tabindex="-1"><i class="fa fa-caret-down"></i></button><button type="button" class="btn btn-primary" id="ip-show"><i class="fa fa-list"></i> {{ $t('install.show_ports') }}</button></span></div>
        <div id="ip-picker" style="display: none; margin-top: 12px">
                <form method="post" action="{{ $base }}">
                    @csrf
                    <input type="hidden" name="action" value="install_mark"><input type="hidden" name="dev" id="ip-dev">
                    <div style="display: flex; gap: 8px; align-items: center; margin-bottom: 6px">
                        <strong id="ip-title"></strong>
                        <input id="ip-filter" class="form-control input-sm" style="width: 220px" placeholder="{{ $t('install.filter') }}">
                        <button type="submit" class="btn btn-success btn-sm"><i class="fa fa-plus"></i> {{ $t('install.mark_sel') }}</button>
                    </div>
                    <div style="max-height: 360px; overflow: auto; border: 1px solid rgba(0,0,0,.1); border-radius: 4px">
                        <table class="table table-condensed table-hover" style="margin: 0"><thead><tr><th style="width: 30px"><input type="checkbox" id="ip-all"></th><th>{{ $t('col.port') }}</th><th>{{ $t('install.alias') }}</th><th class="text-right">MAC</th><th></th></tr></thead><tbody id="ip-rows"></tbody></table>
                    </div>
                </form>
            </div>
            </div>
            <form method="post" action="{{ $base }}" class="ip-setup">
                @csrf
                <input type="hidden" name="action" value="install_deadline">
                <h5><i class="fa fa-sliders"></i> {{ $t('install.setup') }}
                    <i class="fa fa-info-circle text-info" style="cursor: help" title="{{ strip_tags($t('install.explain')) }}"></i></h5>
                <div class="ip-row">
                    <span class="ip-lab">{{ $t('install.deadline') }}</span>
                    <span style="white-space: nowrap"><input type="number" name="install_deadline" min="1" max="365" value="{{ $settings['install_deadline'] }}" class="form-control input-sm" style="width: 75px; display: inline-block" onchange="this.form.submit()"> {{ $t('install.days') }}</span>
                    <span class="ip-desc"><i class="fa fa-check text-success"></i> {{ $t('install.opt_new') }}: {{ $t('install.always') }}</span>
                </div>
                @foreach(['install_service' => 'service', 'install_no_netbox' => 'no_netbox'] as $key => $lab)
                    <div class="ip-row">
                        <span class="ip-lab" title="{{ $t('install.opt_'.$lab.'_h') }}">{{ $t('install.opt_'.$lab) }}</span>
                        <span class="ip-seg">
                            @foreach(['case' => 'fa-eye', 'info' => 'fa-list'] as $val => $ic)
                                <label class="{{ $settings[$key] === $val ? 'on' : '' }}">
                                    <input type="radio" name="{{ $key }}" value="{{ $val }}" @checked($settings[$key] === $val) onchange="this.form.submit()">
                                    <i class="fa {{ $ic }}"></i> {{ $t('install.o_'.$val) }}
                                </label>
                            @endforeach
                        </span>
                        <span class="ip-desc">{{ $settings[$key] === 'case' ? $t('install.o_case_'.$lab) : $t('install.o_info_h') }}</span>
                    </div>
                @endforeach
            </form>
        </div>
        <script>
            (function () {
                var sw = document.getElementById('ip-switch'), rows = document.getElementById('ip-rows'), box = document.getElementById('ip-picker'),
                    url = @js(url('plugin/librefdb-history').'?tab=install&ports='), T = @js(['none' => $t('install.e_not_found'), 'watched' => $t('install.watched_now')]);
                function esc(v) { var d = document.createElement('div'); d.textContent = v == null ? '' : v; return d.innerHTML; }
                function load() {
                    if (!sw.value.trim()) return;
                    fetch(url + encodeURIComponent(sw.value.trim()), {credentials: 'same-origin', headers: {'Accept': 'application/json'}}).then(function (r) { return r.json(); }).then(function (d) {
                        box.style.display = '';
                        if (!d.switch) { document.getElementById('ip-title').textContent = T.none; rows.innerHTML = ''; return; }
                        document.getElementById('ip-title').textContent = d.switch + ' (' + d.ports.length + ')';
                        document.getElementById('ip-dev').value = d.dev;
                        rows.innerHTML = d.ports.map(function (p) {
                            return '<tr data-f="' + esc((p.port + ' ' + p.alias).toLowerCase()) + '"><td>' + (p.watched ? '<i class="fa fa-check text-success"></i>' : '<input type="checkbox" name="pk[]" value="' + esc(p.pk) + '">')
                                + '</td><td><strong>' + esc(p.port) + '</strong></td><td class="text-muted">' + esc(p.alias) + '</td><td class="text-right">' + p.macs + '</td><td>'
                                + (p.watched ? '<span class="label label-success">' + esc(T.watched) + '</span>' : '') + '</td></tr>';
                        }).join('');
                    });
                }
                document.getElementById('ip-show').addEventListener('click', load);
                sw.addEventListener('change', load);
                sw.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); load(); } });
                document.getElementById('ip-filter').addEventListener('input', function () {
                    var q = this.value.toLowerCase();
                    rows.querySelectorAll('tr').forEach(function (tr) { tr.style.display = tr.dataset.f.indexOf(q) >= 0 ? '' : 'none'; });
                });
                document.getElementById('ip-all').addEventListener('change', function () {
                    var on = this.checked;
                    rows.querySelectorAll('tr').forEach(function (tr) { if (tr.style.display !== 'none') { var c = tr.querySelector('input[type=checkbox]'); if (c) c.checked = on; } });
                });
            })();
        </script>
    </div>
@endif

{{-- summary over all watched ports (30 days) --}}
@if($iPorts)
    @php
        $tot = ['red' => 0, 'late' => 0, 'wait' => 0, 'done' => 0, 'svc' => 0, 'info' => 0];
        foreach ($iPorts as $pp) { foreach (['red', 'late', 'wait', 'done'] as $k) { $tot[$k] += $pp['cnt'][$k]; } $tot['svc'] += $pp['svc']; $tot['info'] += $pp['info']; }
    @endphp
    <form method="get" action="{{ url('plugin/librefdb-history') }}" class="form-inline" style="margin: 0 0 10px">
        <input type="hidden" name="tab" value="install">
        <a class="btn btn-default btn-sm" href="{{ $link(['nd' => $ndPrev]) }}"><i class="fa fa-chevron-left"></i></a>
        <input type="date" max="{{ date('Y-m-d') }}" name="nd" value="{{ $iNewDay }}" class="form-control input-sm" onchange="this.form.submit()" style="width: 150px">
        @if(! $ndToday)<a class="btn btn-default btn-sm" href="{{ $link(['nd' => $ndNext]) }}"><i class="fa fa-chevron-right"></i></a>@else<span class="btn btn-default btn-sm disabled"><i class="fa fa-chevron-right"></i></span>@endif
        @if(! $ndToday)<a class="btn btn-default btn-sm" href="{{ $link([]) }}">{{ $t('install.today') }}</a>@endif
        <span class="ip-newbar @if($iNewTotal) has @endif">NEW: <b>{{ $iNewTotal }}</b> MAC</span>
    </form>
    <div class="ip-chips" style="margin: 0 0 12px; align-items: center"><strong style="margin-right: 4px">{{ $t('install.total') }}:</strong>
        @foreach(['red', 'late', 'wait', 'done'] as $st)<span class="ip-chip {{ $tot[$st] ? 'ip-'.$st : 'zero' }}">{{ $tot[$st] }} {{ $stLabel[$st] }}</span>@endforeach
        <span class="ip-chip {{ $tot['svc'] ? 'ip-svc' : 'zero' }}">🔧 {{ $tot['svc'] }} {{ $t('install.svc_chip') }}</span>
        <span class="ip-chip {{ $tot['info'] ? 'ip-info' : 'zero' }}">ℹ {{ $tot['info'] }} {{ $t('install.info_chip') }}</span>
    </div>
@endif

{{-- port cards: watched now / previously watched --}}
@foreach(['now' => true, 'before' => false] as $part => $active)
    @php $list = array_filter($iPorts, fn ($p) => $p['active'] === $active); @endphp
    <h4 style="margin-top: 6px">{{ $t('install.'.$part) }} <span class="badge">{{ count($list) }}</span>
        @if($active && $iPorts)<a class="btn btn-default btn-xs" href="{{ $link(['p' => 'all', 'per' => $r['per'], 'd' => $r['d']]) }}" style="margin-left: 8px"><i class="fa fa-th-list"></i> {{ $t('install.all_ports') }}</a>@endif</h4>
    @if(! $list)<p class="text-muted small">{{ $t('install.none_'.$part) }}</p>@endif
    <div class="ip-cards">
        @foreach($list as $p)
            @php $mx = max(1, max($p['spark'])); @endphp
            <div class="ip-card {{ $p['new_day'] ? 'hasnew' : '' }} {{ $active ? '' : 'off' }} {{ $iSel === $p['key'] ? 'sel' : '' }}">
                <a href="{{ $link(['p' => $p['key'], 'per' => $r['per'], 'd' => $r['d']]) }}" style="color: inherit; text-decoration: none; display: block">
                    <h4><i class="fa {{ $active ? 'fa-dot-circle-o text-success' : 'fa-circle-o text-muted' }}"></i> {{ $p['switch'] }} · {{ $p['port'] }}</h4>
                    <div class="alias">{{ $p['alias'] }}</div>
                    @if($p['new_day'])<span class="ip-chip ip-newchip" title="{{ $iNewDay }} {{ substr($p['new_last'], 11, 5) }}">NEW: {{ $p['new_day'] }} MAC</span>@endif
                    <div class="ip-chips ip-chips4">
                        @foreach(['red', 'late', 'wait', 'done'] as $st)
                            <span class="ip-chip {{ $p['cnt'][$st] ? 'ip-'.$st : 'zero' }}" title="{{ $stLabel[$st] }}"><b>{{ $p['cnt'][$st] }}</b> {{ $stLabel[$st] }}</span>
                        @endforeach
                    </div>
                    @if($p['mv_in'] || $p['mv_out'])
                    <div class="ip-chips ip-chips2" style="margin-top: 0">
                        @if($p['mv_in'])<span class="ip-chip" style="background: #31708f" title="{{ implode("\n", $p['mv_in_tip']) }}">⇄ <b>{{ $p['mv_in'] }}</b> {{ $t('install.mv_in_chip') }}</span>@endif
                        @if($p['mv_out'])<span class="ip-chip" style="background: #777" title="{{ implode("\n", $p['mv_out_tip']) }}">⇄ <b>{{ $p['mv_out'] }}</b> {{ $t('install.mv_out_chip') }}</span>@endif
                    </div>
                    @endif
                    @if($p['svc'] || $p['info'])
                    <div class="ip-chips ip-chips2" style="margin-top: 0">
                        @if($p['svc'])<span class="ip-chip ip-svc" title="{{ $t('install.service_help') }}">🔧 <b>{{ $p['svc'] }}</b> {{ $t('install.svc_chip') }}</span>@endif
                        @if($p['info'])<span class="ip-chip ip-info" title="{{ $t('install.service_help') }}">ℹ <b>{{ $p['info'] }}</b> {{ $t('install.info_chip') }}</span>@endif
                    </div>
                    @endif
                    @if(array_sum($p['spark']) > 0)
                        <div class="ip-spark" title="{{ $t('install.spark') }}">@foreach($p['spark'] as $i => $v)<span title="{{ $p['days'][$i] }}: {{ $v }}" style="height: {{ round($v / $mx * 100) }}%"></span>@endforeach</div>
                    @else
                        <div class="ip-meta" style="margin: 6px 0 0">{{ $t('install.no_new') }}</div>
                    @endif
                    <div class="ip-meta">{{ $t('install.watched') }}: @foreach($p['periods'] as [$f, $to]){{ $f }} – {{ $to ?? $t('install.today') }}@if(! $loop->last), @endif @endforeach</div>
                </a>
                @if($p['port_id'])<a href="{{ url('device/device='.$p['dev'].'/tab=port/port='.$p['port_id']).'/' }}" target="_blank" rel="noopener" class="text-muted" style="position: absolute; top: 10px; right: {{ $isAdmin && $active ? '104' : '12' }}px" title="{{ $t('install.lnms_port') }}"><i class="fa fa-external-link"></i></a>@endif
                @if($isAdmin && $active)
                    <form method="post" action="{{ $base }}" style="position: absolute; top: 6px; right: 10px" onsubmit="return confirm(@js($t('install.unmark_confirm')))">
                        @csrf<input type="hidden" name="action" value="install_unmark"><input type="hidden" name="dev" value="{{ $p['dev'] }}"><input type="hidden" name="pk" value="{{ $p['pk'] }}">
                        <button type="submit" class="btn btn-default btn-xs" title="{{ $t('install.unmark') }}"><i class="fa fa-stop"></i> {{ $t('install.stop') }}</button>
                    </form>
                @endif
            </div>
        @endforeach
    </div>
@endforeach

{{-- detail of the chosen port / all ports --}}
@if($iSel)
    <div class="panel panel-default" id="librefdb-results">
        <div class="panel-heading" style="display: flex; flex-wrap: wrap; gap: 10px; align-items: center">
            <strong style="font-size: 15px">{{ $iSel === 'all' ? $t('install.all_ports') : $iPorts[$iSel]['switch'].' · '.$iPorts[$iSel]['port'] }}</strong>
            @if($iSel !== 'all' && $iPorts[$iSel]['port_id'])<a href="{{ url('device/device='.$iPorts[$iSel]['dev'].'/tab=port/port='.$iPorts[$iSel]['port_id']).'/' }}" target="_blank" rel="noopener" title="{{ $t('install.lnms_port') }}"><i class="fa fa-external-link"></i></a>@endif
            <span class="btn-group btn-group-sm">
                @foreach(['day', 'week', 'month', 'custom'] as $pp)
                    <a class="btn {{ $r['per'] === $pp ? 'btn-primary' : 'btn-default' }}" href="{{ $selQ(['per' => $pp]) }}">{{ $t('install.p_'.$pp) }}</a>
                @endforeach
            </span>
            @if($r['per'] !== 'custom')
                <a class="btn btn-default btn-sm" href="{{ $selQ(['d' => $r['prev']]) }}"><i class="fa fa-chevron-left"></i></a>
                <strong>{{ $r['a']->format('d.m.Y') }}@if($r['per'] !== 'day') – {{ $r['b']->format('d.m.Y') }}@endif</strong>
                @if($r['hasNext'])<a class="btn btn-default btn-sm" href="{{ $selQ(['d' => $r['next']]) }}"><i class="fa fa-chevron-right"></i></a>@else<span class="btn btn-default btn-sm disabled"><i class="fa fa-chevron-right"></i></span>@endif
            @else
                <form method="get" action="{{ url('plugin/librefdb-history') }}" class="form-inline" style="display: inline">
                    <input type="hidden" name="tab" value="install"><input type="hidden" name="p" value="{{ $iSel }}"><input type="hidden" name="per" value="custom">
                    <input type="date" max="{{ date('Y-m-d') }}" name="from" value="{{ $r['from'] }}" class="form-control input-sm"> – <input type="date" max="{{ date('Y-m-d') }}" name="to" value="{{ $r['to'] }}" class="form-control input-sm">
                    <button class="btn btn-default btn-sm">{{ $t('stats.apply') }}</button>
                </form>
            @endif
            @if($iSel !== 'all')<a class="btn btn-success btn-sm" style="margin-left: auto" href="{{ $selQ(['pdf' => 1]) }}"><i class="fa fa-file-pdf-o"></i> {{ $t('install.pdf') }}</a>@endif
        </div>
        <div class="panel-body">
            <div class="ip-sum">
                <div class="all"><b>{{ $iSum['all'] }}</b>{{ $t('install.new_macs') }}</div>
                @foreach(['done', 'red', 'late', 'wait'] as $st)<div class="ip-{{ $st }}"><b>{{ $iSum[$st] }}</b>{{ $stLabel[$st] }}</div>@endforeach
            </div>
            @php $mx = max(1, max(array_map('array_sum', $iDays ?: [[0]]))); @endphp
            @if(count($iDays) > 1)
                <div class="ip-chart">
                    @foreach($iDays as $day => $v)
                        <div class="col" style="height: {{ round(array_sum($v) / $mx * 100) }}%" title="{{ \Illuminate\Support\Carbon::parse($day)->format('d.m.Y') }}: {{ array_sum($v) }} · {{ implode(' · ', array_map(fn ($k) => $v[$k].' '.$stLabel[$k], array_keys(array_filter($v)))) }}">
                            @foreach(['done', 'wait', 'late', 'red'] as $st)@if($v[$st])<i class="ip-{{ $st }}" style="flex: {{ $v[$st] }}"></i>@endif @endforeach
                        </div>
                    @endforeach
                </div>
                <div class="small text-muted" style="display: flex; justify-content: space-between"><span>{{ $r['a']->format('d.m.') }}</span><span>{{ $r['b']->format('d.m.') }}</span></div>
            @endif
        </div>
        <div class="ip-filter" id="ip-filter-bar">
            <span><strong>{{ $t('install.f_status') }}:</strong>
                <label class="radio-inline"><input type="radio" name="ipf-st" value="" checked> {{ $t('install.f_all') }}</label>
                @foreach(['red', 'late', 'wait', 'done'] as $st)<label class="radio-inline"><input type="radio" name="ipf-st" value="{{ $st }}"> {{ $stLabel[$st] }}</label>@endforeach</span>
            <span><strong>{{ $t('install.f_reason') }}:</strong>
                <label class="radio-inline"><input type="radio" name="ipf-rs" value="" checked> {{ $t('install.f_all') }}</label>
                @foreach(['new', 'no_netbox', 'service'] as $rs)<label class="radio-inline"><input type="radio" name="ipf-rs" value="{{ $rs }}"> {{ $t('install.r_'.$rs) }}</label>@endforeach</span>
        </div>
        <script>
            (function () {
                var bar = document.getElementById('ip-filter-bar');
                function apply() {
                    var st = bar.querySelector('input[name=ipf-st]:checked').value, rs = bar.querySelector('input[name=ipf-rs]:checked').value;
                    document.querySelectorAll('tr[data-st]').forEach(function (tr) { tr.style.display = ((!st || tr.dataset.st === st) && (!rs || tr.dataset.rs === rs)) ? '' : 'none'; });
                }
                bar.addEventListener('change', apply);
            })();
        </script>
        <table class="table table-condensed table-striped librefdb-grid" data-grid="install-cases" style="margin-bottom: 0">
            <thead><tr><th data-col="st"></th><th data-col="mac">MAC</th>@if($iSel === 'all')<th data-col="port">{{ $t('col.port') }}</th>@endif<th data-col="vendor">{{ $t('col.vendor') }}</th>
                <th data-col="seen">{{ $t('install.on_port') }}</th><th data-col="life">{{ $t('install.life') }}</th><th data-col="where">{{ $t('install.where') }}</th><th data-col="nb">NetBox</th></tr></thead>
            <tbody>
            @forelse($iCases as $c)
                <tr data-st="{{ $c->status }}" data-rs="{{ $c->reason ?? 'new' }}">
                    <td><span class="ip-chip ip-{{ $c->status }}">{{ $stLabel[$c->status] }}</span>
                        <br><small class="text-muted">{{ ['new' => '🆕 '.$t('install.r_new'), 'no_netbox' => '⚠ '.$t('install.r_no_netbox'), 'service' => '🔧 '.$t('install.r_service')][$c->reason ?? 'new'] ?? '' }}</small></td>
                    <td style="white-space: nowrap"><a href="{{ url('plugin/librefdb-history') }}?tab=mac&mac={{ $c->mac_address }}"><code>{{ $macFmt($c->mac_address) }}</code></a>
                        <a href="#" class="librefdb-copy" data-copy="{{ $macFmt($c->mac_address) }}"><i class="fa fa-clipboard"></i></a></td>
                    @if($iSel === 'all')<td>{{ $c->port_label }}</td>@endif
                    <td>{{ $c->vendor }}</td>
                    <td style="white-space: nowrap">{{ $dt($c->seen_at) }}<br><small class="text-muted">{{ $t('install.deadline_short') }} {{ $dt($c->deadline) }}</small></td>
                    <td><div class="ip-life">
                        <span class="ip-step ok">① {{ $t('install.st_port') }}</span><span class="ip-line"></span>
                        <span class="ip-step {{ $c->elsewhere_at ? 'ok' : ($c->status === 'late' ? 'bad' : '') }}">② {{ $t('install.st_else') }}</span><span class="ip-line"></span>
                        <span class="ip-step {{ $c->netbox_at ? 'ok' : (in_array($c->status, ['late', 'red'], true) ? 'bad' : '') }}">③ NetBox</span>
                    </div></td>
                    <td>@if($c->elsewhere_at){{ $c->elsewhere_place }}<br><small class="text-muted">{{ $dt($c->elsewhere_at) }}@if($c->elsewhere_mac && $c->elsewhere_mac !== $c->mac_address) · {{ $t('install.via') }} {{ $macFmt($c->elsewhere_mac) }}@endif</small>@elseif($c->moved)<span style="color: #31708f">⇄ {{ $t('install.moved_marked') }}</span>
                        @foreach($c->moved as $mv)<br><small>{{ $c->port_label }} → <a href="{{ $selQ(['p' => $mv[0]]) }}"><b>{{ $mv[1] }}</b></a>@if($mv[4]) <a href="{{ url('device/device='.$mv[3].'/tab=port/port='.$mv[4]).'/' }}" target="_blank" rel="noopener" class="text-muted"><i class="fa fa-external-link"></i></a>@endif <span class="text-muted">{{ $dt($mv[2]) }}</span></small>@endforeach
                        @else<span class="text-muted">—</span>@endif</td>
                    <td>@if($c->netbox_at)@if($c->netbox_url)<a href="{{ $c->netbox_url }}" target="_blank" rel="noopener">{{ $c->netbox_name }}</a>@else{{ $c->netbox_name }}@endif<br><small class="text-muted">{{ $dt($c->netbox_at) }}</small>@else<span class="text-danger">{{ $t('netbox.not_in') }}</span>
                        <br><small class="text-muted">{{ ! empty($c->nb_before) ? $t('install.nb_before').': '.$c->nb_before : $t('install.nb_never') }}</small>
                        @endif</td>
                </tr>
            @empty
                <tr><td colspan="8" class="text-muted">{{ $t('install.no_cases') }}</td></tr>
            @endforelse
            </tbody>
        </table>
        @if($iSel !== 'all')
            <div class="panel-heading" style="border-top: 1px solid rgba(0,0,0,.1)"><strong>⇄ {{ $t('install.moved_in') }}</strong> <span class="badge">{{ count($iMovedIn) }}</span></div>
            @if(empty($iMovedIn))<div class="panel-body text-muted small">{{ $t('install.moved_none') }}</div>@endif
            <table class="table table-condensed" style="margin: 0"><tbody>
                @foreach($iMovedIn as $m)
                    <tr><td><a href="{{ url('plugin/librefdb-history') }}?tab=mac&mac={{ $m->mac_address }}"><code>{{ $macFmt($m->mac_address) }}</code></a> <a href="#" class="librefdb-copy" data-copy="{{ $macFmt($m->mac_address) }}"><i class="fa fa-clipboard"></i></a></td>
                        <td>{{ $m->vendor }}</td>
                        <td>{{ $t('install.moved_from') }} <a href="{{ $selQ(['p' => $m->from_key]) }}"><b>{{ $m->from_label }}</b></a> → {{ $t('install.moved_here') }} <span class="text-muted">{{ $dt($m->at) }}</span></td>
                        <td>@if($m->online)<span class="label label-success">online</span>@else<span class="text-muted">offline · {{ $dt($m->last) }}</span>@endif</td></tr>
                @endforeach
            </tbody></table>
        @endif
        @if($iService)
            @php
                $svcGroups = ['svc' => collect($iService)->filter(fn ($c) => $c->nb), 'info' => collect($iService)->filter(fn ($c) => ! $c->nb)];
            @endphp
            <div class="panel-heading" style="border-top: 1px solid rgba(0,0,0,.1)"><strong><i class="fa fa-wrench"></i> {{ $t('install.service') }}</strong> <span class="badge">{{ count($iService) }}</span>
                <small class="text-muted">{{ $t('install.service_help') }}</small></div>
            <div class="panel-body">
                <div class="ip-svc-grid">
                    @foreach($iService as $c)
                        <div class="ip-svc-frame">
                            <div class="ip-svc-head">
                                <span class="ip-chip ip-{{ $c->nb ? 'svc' : 'info' }}">{{ $c->nb ? '🔧' : 'ℹ' }}</span>
                                @if($c->nb_url)<a href="{{ $c->nb_url }}" target="_blank" rel="noopener"><strong>{{ $c->nb }}</strong></a>@elseif($c->nb)<strong>{{ $c->nb }}</strong>@else<span class="text-danger">{{ $t('netbox.not_in') }}</span>@endif
                                · <a href="{{ url('plugin/librefdb-history') }}?tab=mac&mac={{ $c->mac_address }}"><code>{{ $macFmt($c->mac_address) }}</code></a>
                                <a href="#" class="librefdb-copy" data-copy="{{ $macFmt($c->mac_address) }}"><i class="fa fa-clipboard"></i></a>
                                <span class="text-muted">· {{ $c->vendor }}</span>
                            </div>
                            <div class="ip-svc-step"><i class="fa fa-wrench text-muted"></i> <b>{{ $t('install.svc_step_service') }}</b><br>
                                <span class="text-muted">{{ $t('install.tree_prev') }}:</span> {{ ($iSel === 'all' ? $c->port_label.' ← ' : '').($c->before ?: '—') }}@if($c->before_at) <span class="text-muted">({{ $t('install.last_there') }} {{ $dt($c->before_at) }})</span>@endif<br>
                                <span class="text-muted">{{ $t('install.on_port') }}</span> {{ $dt($c->seen_at) }}</div>
                            <div class="ip-svc-arrow">│</div>
                            @if($c->cur_online)
                                <div class="ip-svc-step ip-svc-back"><i class="fa fa-check-circle"></i> <b>{{ $t('install.svc_step_back') }}</b><br>{{ $c->cur_place }} <span class="text-muted">· {{ $t('install.svc_since') }} {{ $dt($c->cur_at) }}</span></div>
                            @else
                                <div class="ip-svc-step ip-svc-off"><i class="fa fa-pause-circle"></i> <b>{{ $t('install.svc_step_off') }}</b>@if($c->cur_at)<br><span class="text-muted">{{ $t('install.svc_since') }} {{ $dt($c->cur_at) }}@if($c->cur_place) · {{ $c->cur_place }}@endif</span>@endif</div>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    </div>
@endif
@include('librefdb-history::partials.suggest')
