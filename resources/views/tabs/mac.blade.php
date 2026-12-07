@php
    $macText = strtoupper(implode(':', str_split($mac, 2)));
    $first = $places[0]['entry'] ?? null;
    $rangeLabel = fn ($k) => match ((string) $k) { '1' => '24 h', '7' => $t('story.r7'), '30' => $t('story.r30'), '90' => $t('story.r90'), '365' => $t('story.r365'), default => $t('story.all') };
    $icon = ['new' => '★', 'move_port' => '▲', 'move_sw' => '▲', 'vlan' => '+', 'netbox' => '◆', 'rename' => '●'];
    $byType = fn (array $types) => array_values(array_filter($events, fn ($e) => in_array($e['type'], $types, true)));
    $groups = [
        'move_port' => [$t('story.g_move_port'), $byType(['move_port'])],
        'move_sw' => [$t('story.g_move_sw'), $byType(['move_sw'])],
        'move_vlan' => [$t('story.g_move_vlan'), $byType(['vlan'])],
        'other' => [$t('story.g_other'), $byType(['rename', 'netbox'])],
    ];
@endphp
<div class="panel panel-default">
    <div class="panel-body">
        @if(strlen($mac) !== 12 || ! $places)
            <form method="get" action="{{ url('plugin/librefdb-history') }}" class="form-inline" style="margin-bottom: 8px">
                <input type="hidden" name="tab" value="mac">
                <div class="input-group" style="display: inline-table; width: 260px; vertical-align: middle"><input name="mac" value="{{ $macText }}" class="form-control librefdb-suggest librefdb-mac-go" data-suggest="mac" autocomplete="off" placeholder="00:11:22:33:44:55"><span class="input-group-btn"><button type="button" class="btn btn-default librefdb-open" tabindex="-1"><i class="fa fa-caret-down"></i></button></span></div>
                <button type="submit" class="btn btn-primary"><i class="fa fa-history"></i> {{ $t('story.show') }}</button>
            </form>
            @if($netboxOn ?? false)
                <form method="get" action="{{ url('plugin/librefdb-history') }}" class="form-inline" style="margin-bottom: 8px">
                    <input type="hidden" name="tab" value="mac">
                    <div class="input-group" style="display: inline-table; width: 260px; vertical-align: middle"><input name="nbname" value="{{ $nbname ?? '' }}" class="form-control librefdb-suggest librefdb-nb-go" data-suggest="nbname" autocomplete="off" placeholder="{{ $t('netbox.name_field') }}"><span class="input-group-btn"><button type="button" class="btn btn-default librefdb-open" tabindex="-1"><i class="fa fa-caret-down"></i></button></span></div>
                    <button type="submit" class="btn btn-default"><i class="fa fa-cube"></i> {{ $t('story.show') }}</button>
                </form>
                @if(! empty($nbChoices))
                    <div class="alert alert-info">{{ $t('story.nb_choose', ['name' => $nbname]) }}
                        @foreach($nbChoices as $c)
                            <br>@if($c['data'])<a href="{{ url('plugin/librefdb-history') }}?tab=mac&mac={{ $c['mac'] }}"><code>{{ strtoupper(implode(':', str_split($c['mac'], 2))) }}</code></a> <span class="text-success">{{ $t('story.has_data') }}</span>
                            @else<code style="color: #999; background: #eee">{{ strtoupper(implode(':', str_split($c['mac'], 2))) }}</code> <span class="text-muted">{{ $t('story.no_data') }}</span>@endif
                        @endforeach
                    </div>
                @elseif(($nbname ?? '') !== '' && strlen($mac) !== 12)
                    <div class="alert alert-warning">{{ $t('story.nb_none', ['name' => $nbname]) }}</div>
                @endif
            @endif
            @if($dbError)<div class="alert alert-danger">{{ $dbError }}</div>
            @elseif(strlen($mac) !== 12)<p class="text-muted">{{ $t('story.intro') }}</p>
            @else<div class="alert alert-warning">{{ $t('search.nothing') }}</div>@endif
        @else
            {{-- header: MAC (big, copy), vendor, NetBox name --}}
            <div style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 10px">
                <div>
                    <div style="font-size: 26px; font-family: monospace; font-weight: bold; line-height: 1.1">
                        <span id="librefdb-mac">{{ strtoupper($macText) }}</span>
                        <button type="button" class="btn btn-default btn-xs" style="vertical-align: middle" title="{{ $t('log.copy') }}"
                                onclick="var b=this,t=document.getElementById('librefdb-mac').textContent;var d=function(){b.innerHTML='<i class=\'fa fa-check\'></i>';setTimeout(function(){b.innerHTML='<i class=\'fa fa-clipboard\'></i>'},1500)};if(navigator.clipboard&&window.isSecureContext){navigator.clipboard.writeText(t).then(d)}else{var a=document.createElement('textarea');a.value=t;document.body.appendChild(a);a.select();document.execCommand('copy');a.remove();d()}"><i class="fa fa-clipboard"></i></button>
                    </div>
                    @php $pl = fn ($x) => ($x->device_display ?: ($x->device_sysname ?: $x->device_hostname)).' · port '.$x->port_ifname.' · VLAN '.($x->vlan ?: '—'); @endphp
                    <div class="text-muted">{{ $first->vendor ?: '—' }} ·
                        @if($head['online'])<span class="text-success"><i class="fa fa-circle"></i> {{ $t('story.online_now') }}</span>
                        @else<span class="text-danger"><i class="fa fa-circle"></i> {{ $t('story.offline_since', ['time' => $head['last']]) }}</span>@endif
                    </div>
                    <div class="small"><span class="text-muted">{{ $t('story.first_seen') }}:</span> <strong>{{ $head['first'] }}</strong> <span class="text-muted">({{ $pl($head['first_e']) }})</span></div>
                    <div class="small"><span class="text-muted">{{ $t('story.last_seen') }}:</span> <strong>{{ $head['last'] }}</strong> <span class="text-muted">({{ $pl($head['last_e']) }})</span></div>
                    @php $pOn = $periods['online_pct'] ?? 0; $pOff = $periods['offline_pct'] ?? 0; @endphp
                    <div class="small" style="margin-top: 6px">
                        <span class="text-muted">{{ $t('story.in_period') }} ({{ $range === 'custom' ? $from->format('d.m.Y').' – '.$to->format('d.m.Y') : $rangeLabel($range) }}):</span>
                        <strong class="text-success">{{ $pOn }} % online</strong> ({{ $periods['online_total'] ?? '0' }}) ·
                        <strong class="text-danger">{{ $pOff }} % offline</strong> ({{ $periods['offline_total'] ?? '0' }})
                        <div class="librefdb-pct"><span class="on" style="width: {{ $pOn }}%"></span><span class="off" style="width: {{ $pOff }}%"></span></div>
                    </div>
                    @if($nbState)
                        <div class="small" style="margin-top: 3px">
                            @if($nbState['running'])<span class="text-info"><i class="fa fa-refresh fa-spin"></i> {{ $t('netbox.st_running') }}</span>
                            @elseif($nbState['by_id'] || $nbState['by_mac'])<span class="text-warning"><i class="fa fa-eye"></i> {{ $t($nbState['by_mac'] ? 'netbox.st_watch_mac' : 'netbox.st_watch', ['min' => $nbState['every']]) }}</span>
                                @if($nbState['checked'])<span class="text-muted">· {{ $t('netbox.watch_last') }} {{ $nbState['checked'] }}</span>@endif
                                @if($nbState['next'])<span class="text-muted">· {{ $t('netbox.st_until', ['time' => $nbState['next']]) }}</span>@endif
                            @else<span class="text-success"><i class="fa fa-check"></i> {{ $t('netbox.st_ok') }}</span>@endif
                            @if($nbState['index'])<span class="text-muted">· NetBox index {{ $nbState['index'] }}@if($nbState['next']), {{ $t('netbox.st_next') }} ~{{ $nbState['next'] }}@endif</span>@endif
                            @if(! $netboxNames)<span class="text-muted">· {{ $t('netbox.not_in') }}</span>@endif
                        </div>
                    @endif
                    @foreach($netboxNames as $nb)
                        <div>
                            <img src="data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16'><circle cx='8' cy='8' r='7' fill='%2300a3a3'/></svg>" style="height: 10px">
                            NetBox:
                            @if($nb->deleted_at && ($nb->mac_removed ?? false))<a href="{{ $nb->url }}" target="_blank" rel="noopener" class="text-muted">{{ $nb->name }}</a> <span class="label label-warning"><i class="fa fa-exchange"></i> {{ $t('netbox.removed') }} {{ \Illuminate\Support\Carbon::parse($nb->deleted_at)->format('d.m.Y') }}</span>
                            @elseif($nb->url && ! $nb->deleted_at)<a href="{{ $nb->url }}" target="_blank" rel="noopener"><strong>{{ $nb->name }}</strong> <i class="fa fa-external-link"></i></a>
                            @else<s>{{ $nb->name }}</s> <span class="label label-default"><i class="fa fa-trash"></i> {{ $t('netbox.deleted') }}</span>@endif
                            @if($nb->tenant)<span class="text-muted">· {{ $nb->tenant }}</span>@endif
                            @if(! empty($nb->prev_name))<br><small class="text-muted" style="margin-left: 14px"><i class="fa fa-pencil"></i> {{ $t('device.former') }}: <s>{{ $nb->prev_name }}</s> → {{ $nb->name }} · {{ $nb->renamed_at }}</small>@endif
                        </div>
                    @endforeach
                </div>
                <form method="get" action="{{ url('plugin/librefdb-history') }}" class="form-inline">
                    <input type="hidden" name="tab" value="mac">
                    <div class="input-group input-group-sm" style="display: inline-table; width: 210px; vertical-align: middle"><input name="mac" value="{{ $macText }}" class="form-control librefdb-suggest librefdb-mac-go" data-suggest="mac" autocomplete="off"><span class="input-group-btn"><button type="button" class="btn btn-default librefdb-open" tabindex="-1"><i class="fa fa-caret-down"></i></button></span></div>
                    <button type="submit" class="btn btn-default btn-sm"><i class="fa fa-search"></i></button>
                </form>
                @if($netboxOn ?? false)
                    <form method="get" action="{{ url('plugin/librefdb-history') }}" class="form-inline" style="margin-top: 4px">
                        <input type="hidden" name="tab" value="mac">
                        <div class="input-group input-group-sm" style="display: inline-table; width: 210px; vertical-align: middle"><input name="nbname" class="form-control librefdb-suggest librefdb-nb-go" data-suggest="nbname" autocomplete="off" placeholder="{{ $t('netbox.name_field') }}"><span class="input-group-btn"><button type="button" class="btn btn-default librefdb-open" tabindex="-1"><i class="fa fa-caret-down"></i></button></span></div>
                        <button type="submit" class="btn btn-default btn-sm"><i class="fa fa-cube"></i></button>
                    </form>
                @endif
            </div>

            {{-- timeline across the whole width, events on the axis --}}
            @php
                $clusters = [];
                foreach (collect($events)->sortBy('ts') as $ev) {
                    $last = count($clusters) - 1;
                    if ($last >= 0 && $ev['left'] - $clusters[$last]['left'] < 1.5) { $clusters[$last]['items'][] = $ev; }
                    else { $clusters[] = ['left' => $ev['left'], 'items' => [$ev]]; }
                }
            @endphp
            <div class="btn-group btn-group-xs" style="margin-top: 12px" id="librefdb-view-btns">
                <button type="button" class="btn btn-default active" data-view="axis"><i class="fa fa-align-left"></i> {{ $t('story.view_axis') }}</button>
                <button type="button" class="btn btn-default" data-view="clock"><i class="fa fa-clock-o"></i> {{ $t('story.view_clock') }}</button>
            </div>
            @include('librefdb-history::partials.story_clock')
            <div class="librefdb-story" id="librefdb-view-axis" style="margin-top: 8px">
                <div class="librefdb-story-row librefdb-story-axis">
                    <div class="librefdb-story-label"></div>
                    <div class="librefdb-story-track" style="background: none; border: 0">
                        @foreach($ticks as $tk)<span style="position: absolute; left: {{ $tk['left'] }}%; transform: translateX(-50%); white-space: nowrap">{{ $tk['label'] }}</span>@endforeach
                    </div>
                    <div class="librefdb-story-state"></div>
                </div>
                <div class="librefdb-story-row" style="border-bottom: 0">
                    <div class="librefdb-story-label text-muted small">{{ $t('story.events') }}</div>
                    <div class="librefdb-story-track" style="background: none">
                        @foreach($clusters as $c)
                            @php $types = array_unique(array_column($c['items'], 'type')); $type = count($types) === 1 ? $types[0] : 'mixed'; @endphp
                            <span class="librefdb-ev librefdb-ev-{{ $type }}" style="left: {{ $c['left'] }}%" data-ev="{{ implode(',', array_column($c['items'], 'id')) }}"
                                  title="{{ implode("\n", array_map(fn ($i) => $i['time'].'  '.$t('story.t_'.$i['type']).': '.$i['text'], $c['items'])) }}">{{ $icon[$type] ?? '◆' }}@if(count($c['items']) > 1)<sup>{{ count($c['items']) }}</sup>@endif</span>
                        @endforeach
                    </div>
                    <div class="librefdb-story-state"></div>
                </div>
                @php $inactive = count(array_filter($places, fn ($p) => ! $p['active'])); @endphp
                @foreach($places as $p)
                    @php $e = $p['entry']; $di = $deviceInfo[$e->librenms_device_id] ?? null; @endphp
                    @if(! $p['active'] && $loop->index === count($places) - $inactive)
                        <div class="librefdb-story-row" style="border-bottom: 0">
                            <a href="#" class="small" onclick="document.querySelectorAll('.librefdb-inactive').forEach(function (r) { r.style.display = r.style.display === 'none' ? '' : 'none'; }); return false;">
                                <i class="fa fa-plus-square-o"></i> {{ $t('story.inactive', ['count' => $inactive]) }}</a>
                        </div>
                    @endif
                    <div class="librefdb-story-row {{ $p['active'] ? '' : 'librefdb-inactive' }}" @if(! $p['active']) style="display: none; opacity: .7" @endif>
                        <div class="librefdb-story-label" title="{{ ($e->device_display ?: ($e->device_sysname ?: $e->device_hostname)).' · '.$e->port_ifname.($e->port_ifalias ? ' · '.$e->port_ifalias : '').' · VLAN '.($e->vlan ?: '—').($e->vlan_name ? ' '.$e->vlan_name : '') }}">
                            <strong>{{ $e->device_display ?: ($e->device_sysname ?: $e->device_hostname) }}</strong>
                            @if($di && $di['deleted'])<span class="label label-default"><i class="fa fa-trash"></i></span>@endif
                            <br><span>port {{ $e->port_ifname }}</span>@if($e->port_ifalias) <span class="text-muted">· {{ $e->port_ifalias }}</span>@endif
                            <br><span class="label label-primary">VLAN {{ $e->vlan ?: '—' }}</span>
                            @if(! empty($e->vlan_url))<a href="{{ $e->vlan_url }}" target="_blank" rel="noopener"><small>{{ $e->vlan_name }}</small></a>
                            @elseif($e->vlan_name)<small class="text-muted">{{ $e->vlan_name }}</small>@endif
                            @if(! empty($e->vlan_group))<small class="text-muted">· {{ $e->vlan_group }}</small>@endif
                        </div>
                        <div class="librefdb-story-track">
                            @foreach($ticks as $tk)<span class="librefdb-grid-line" style="left: {{ $tk['left'] }}%"></span>@endforeach
                            @foreach($p['bars'] as $b)
                                <div class="librefdb-story-bar {{ ['online' => 'on', 'elsewhere' => 'else', 'nodata' => 'nodata'][$b['state']] ?? 'off' }}" style="left: {{ $b['left'] }}%; width: {{ $b['width'] }}%"
                                     title="{{ $b['state'] === 'online' ? $tipOn : ($b['state'] === 'elsewhere' ? $t('story.elsewhere_tip') : ($b['state'] === 'nodata' ? $t('story.nodata_tip', ['time' => $head['since']]) : $tipOff)) }}&#10;{{ $b['from'] }} – {{ $b['to'] ?? $t('story.now') }}&#10;{{ $b['duration'] }}"></div>
                            @endforeach
                        </div>
                        <div class="librefdb-story-state" title="{{ $e->is_online ? $tipOn : $tipOff }}"><i class="fa fa-circle {{ $e->is_online ? 'text-success' : 'text-danger' }}"></i></div>
                    </div>
                @endforeach
            </div>

            {{-- period under the timeline --}}
            <form method="get" action="{{ url('plugin/librefdb-history') }}" class="form-inline" style="margin: 10px 0 4px">
                <input type="hidden" name="tab" value="mac">
                <input type="hidden" name="mac" value="{{ $mac }}">
                <span class="btn-group btn-group-sm">
                    @foreach(\ArK761\LibreFdbHistory\Http\Controllers\HistoryController::STORY_RANGES as $key => $label)
                        <a class="btn {{ $range === (string) $key ? 'btn-primary' : 'btn-default' }}"
                           href="{{ url('plugin/librefdb-history') }}?{{ http_build_query(['tab' => 'mac', 'mac' => $mac, 'range' => $key]) }}">{{ $rangeLabel($key) }}</a>
                    @endforeach
                </span>
                <span style="margin-left: 10px"><i class="fa fa-calendar"></i> {{ $t('story.period') }}</span>
                <input type="date" max="{{ date('Y-m-d') }}" name="date_from" value="{{ $dateFrom ?? $from->toDateString() }}" class="form-control input-sm">
                –
                <input type="date" max="{{ date('Y-m-d') }}" name="date_to" value="{{ $dateTo ?? $to->toDateString() }}" class="form-control input-sm">
                <button type="submit" class="btn btn-default btn-sm">{{ $t('stats.apply') }}</button>
                <span class="small text-muted" style="margin-left: 8px">
                    <span class="librefdb-legend on"></span> online <span class="librefdb-legend off"></span> offline <span class="librefdb-legend else"></span> {{ $t('story.elsewhere') }} <span class="librefdb-legend none"></span> {{ $t('story.not_there') }}
                    @if($head['nodata'])<span class="librefdb-legend nodata"></span> {{ $t('story.nodata') }}@endif
                </span>
            </form>

            {{-- story sections --}}
            <div class="librefdb-story-sections">
                @foreach(['online' => 'success', 'offline' => 'danger'] as $state => $color)
                    <details>
                        <summary><span class="librefdb-sec-title text-{{ $color }}"><i class="fa fa-circle"></i> {{ strtoupper($state) }}</span>
                            <strong>{{ $periods[$state.'_total'] ?? '0' }}</strong>
                            <span class="text-muted">({{ $periods[$state.'_pct'] ?? 0 }} % · {{ count($periods[$state]) }}×)</span></summary>
                        <table class="table table-condensed librefdb-grid" data-grid="story-{{ $state }}" style="width: auto; margin: 4px 0 0 22px">
                            <thead><tr><th data-col="day">{{ $t('story.day') }}</th><th data-col="from">{{ $t('stats.from') }}</th><th data-col="to">{{ $t('stats.to') }}</th><th data-col="duration">{{ $t('sync.duration') }}</th></tr></thead>
                            <tbody>
                            @foreach($periods[$state] as $pr)
                                <tr><td>{{ $pr['day'] }}</td><td>{{ $pr['from'] }}</td><td>{{ $pr['to'] ?? $t('story.now') }}</td><td>{{ $pr['duration'] }}</td></tr>
                            @endforeach
                            </tbody>
                        </table>
                    </details>
                @endforeach
                @foreach($groups as $key => [$title, $list])
                    <details @class(['librefdb-empty' => ! $list])>
                        <summary><span class="librefdb-sec-title">{{ $title }}</span> <strong>{{ count($list) }}</strong></summary>
                        @if($list)
                            <table class="table table-condensed" style="width: auto; margin: 4px 0 0 22px">
                                @foreach($list as $ev)
                                    <tr id="{{ $ev['id'] }}"><td>
                                        <div><strong>{{ $ev['time'] }}</strong> <span class="librefdb-mv-tag librefdb-mv-tag-{{ $ev['type'] }}">{{ $icon[$ev['type']] ?? '◆' }} {{ $t('story.t_'.$ev['type']) }}</span></div>
                                        <div style="margin-top: 4px">@if(! empty($ev['move']))
                                            @php $ch = $ev['move']['changed']; @endphp
                                            <div class="librefdb-mv">
                                                @foreach(['from', 'to'] as $side)
                                                    @php $c = $ev['move'][$side]; @endphp
                                                    @if($side === 'to')<div class="librefdb-mv-arrow">➜</div>@endif
                                                    <div class="librefdb-mv-card librefdb-mv-{{ $side }}">
                                                        <div class="librefdb-mv-head">{{ $t('story.mv_'.$side) }}</div>
                                                        <div @class(['librefdb-mv-sw', 'librefdb-mv-ch' => in_array('sw', $ch)])>{{ $c['sw'] }}</div>
                                                        <div><span @class(['librefdb-mv-ch' => in_array('port', $ch)])>{{ $t('story.port') }} {{ $c['port'] }}</span>
                                                            · <span @class(['librefdb-mv-ch' => in_array('vlan', $ch)])>VLAN {{ $c['vlan'] }}</span></div>
                                                        @if($c['vlan_name'] || $c['alias'])<div class="text-muted small">{{ trim(($c['vlan_name'] ?? '').($c['alias'] ? ' · '.$c['alias'] : ''), ' ·') }}</div>@endif
                                                    </div>
                                                @endforeach
                                            </div>
                                        @else{{ $ev['text'] }}@endif</div></td></tr>
                                @endforeach
                            </table>
                        @endif
                    </details>
                @endforeach
            </div>
        @endif
    </div>
</div>
@include('librefdb-history::partials.suggest')
<script>
    // switch between time axis and circular view (remembered per browser)
    (function () {
        var btns = document.querySelectorAll('#librefdb-view-btns [data-view]');
        if (!btns.length) return;
        var show = function (v) {
            btns.forEach(function (b) { b.classList.toggle('active', b.dataset.view === v); });
            document.getElementById('librefdb-view-axis').style.display = v === 'axis' ? '' : 'none';
            document.getElementById('librefdb-view-clock').style.display = v === 'clock' ? '' : 'none';
            try { localStorage.setItem('librefdb-story-view', v); } catch (e) {}
        };
        btns.forEach(function (b) { b.addEventListener('click', function () { show(b.dataset.view); }); });
        var saved = null; try { saved = localStorage.getItem('librefdb-story-view'); } catch (e) {}
        show(saved === 'clock' ? 'clock' : 'axis');
    })();
    // picking a MAC from the suggestions opens its story right away
    document.querySelectorAll('.librefdb-mac-go').forEach(function (i) {
        i.addEventListener('change', function () { if (i.value.replace(/[^0-9a-f]/gi, '').length === 12) i.form.submit(); });
    });
    // picking a NetBox name from the suggestions opens it right away
    document.querySelectorAll('.librefdb-nb-go').forEach(function (i) {
        i.addEventListener('change', function () { if (i.value.trim() !== '') i.form.submit(); });
    });
    // click a marker on the axis -> open its section below, scroll to it and highlight it
    document.addEventListener('click', function (ev) {
        var m = ev.target.closest('.librefdb-ev[data-ev]');
        if (!m) return;
        var rows = m.dataset.ev.split(',').map(function (id) { return document.getElementById(id); }).filter(Boolean);
        rows.forEach(function (r) { var d = r.closest('details'); if (d) d.open = true; r.classList.add('librefdb-hl'); setTimeout(function () { r.classList.remove('librefdb-hl'); }, 2500); });
        if (rows[0]) rows[0].scrollIntoView({behavior: 'smooth', block: 'center'});
    });
</script>
<style>
    .librefdb-hl td { background: #fff3c4 !important; transition: background .3s; }
    .librefdb-story-row { display: flex; align-items: center; gap: 10px; padding: 5px 0; border-bottom: 1px solid rgba(0,0,0,.06); }
    .librefdb-story-axis { font-size: 11px; color: #888; border-bottom: 0; height: 18px; }
    .librefdb-story-label { flex: 0 0 300px; font-size: 12px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .librefdb-story-track { flex: 1; position: relative; height: 18px; background: rgba(0,0,0,.05); border-radius: 3px; }
    .librefdb-story-state { flex: 0 0 18px; text-align: center; }
    .librefdb-story-bar { position: absolute; top: 0; bottom: 0; border-radius: 2px; cursor: help; }
    .librefdb-story-bar.on, .librefdb-legend.on { background: #5cb85c; }
    .librefdb-story-bar.off, .librefdb-legend.off { background: #d9534f; }
    .librefdb-story-bar.else, .librefdb-legend.else { background: repeating-linear-gradient(135deg, #d6dde4 0 4px, #eef1f4 4px 8px); }
    .librefdb-legend { display: inline-block; width: 14px; height: 10px; border-radius: 2px; vertical-align: middle; }
    .librefdb-legend.none { background: rgba(0,0,0,.08); }
    .librefdb-grid-line { position: absolute; top: -3px; bottom: -3px; width: 1px; background: rgba(0,0,0,.18); z-index: 1; pointer-events: none; }
    .librefdb-ev { position: absolute; top: -1px; transform: translateX(-50%); font-size: 14px; line-height: 18px; cursor: pointer; }
    .librefdb-ev sup { font-size: 9px; }
    .librefdb-ev-move_port, .librefdb-ev-move_sw { color: #337ab7; } .librefdb-ev-netbox { color: #8e44ad; } .librefdb-ev-rename { color: #777; }
    .librefdb-ev-new { color: #f0ad4e; } .librefdb-ev-vlan { color: #31b0d5; font-weight: bold; } .librefdb-ev-mixed { color: #333; }
    .librefdb-story-sections details { border-top: 1px solid rgba(0,0,0,.08); padding: 6px 0; }
    .librefdb-story-sections summary { cursor: pointer; font-size: 14px; }
    .librefdb-sec-title { display: inline-block; min-width: 320px; font-weight: bold; white-space: nowrap; }
    .librefdb-mv { display: flex; align-items: stretch; gap: 10px; flex-wrap: wrap; }
    .librefdb-mv-card { border: 1px solid #ccc; border-left-width: 4px; border-radius: 4px; padding: 5px 10px; min-width: 210px; background: #fafafa; }
    .librefdb-mv-to { border-color: #337ab7; background: #f2f7fc; }
    .librefdb-mv-head { font-size: 10px; text-transform: uppercase; letter-spacing: .5px; color: #888; }
    .librefdb-mv-sw { font-weight: bold; } div.librefdb-mv-ch { display: table; }
    .librefdb-mv-ch { background: #fff3c4; border-radius: 3px; padding: 0 3px; }
    .librefdb-mv-arrow { align-self: center; font-size: 20px; color: #337ab7; }
    .librefdb-mv-tag { display: inline-block; padding: 2px 8px; border-radius: 10px; background: #eaf2fa; color: #337ab7; font-size: 12px; }
    .librefdb-mv-tag-vlan { background: #e6f6fa; color: #1b8eae; } .librefdb-mv-tag-netbox { background: #f3eaf8; color: #8e44ad; } .librefdb-mv-tag-rename { background: #eee; color: #666; }
    @media (max-width: 700px) { .librefdb-mv { flex-direction: column; } .librefdb-mv-arrow { transform: rotate(90deg); align-self: flex-start; margin-left: 20px; } }
    .librefdb-pct { display: flex; width: 360px; max-width: 100%; height: 8px; border-radius: 4px; overflow: hidden; background: rgba(0,0,0,.08); margin-top: 3px; }
    .librefdb-pct .on { background: #5cb85c; } .librefdb-pct .off { background: #d9534f; }
    .librefdb-empty summary { color: #aaa; cursor: default; }
    .librefdb-story-bar.nodata, .librefdb-legend.nodata { background: repeating-linear-gradient(90deg, #e3e3e3 0 2px, transparent 2px 6px); }
    @media (max-width: 700px) { .librefdb-story-label { flex-basis: 140px; } .librefdb-sec-title { min-width: 0; } }
</style>
