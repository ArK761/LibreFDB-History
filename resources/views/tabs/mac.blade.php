@php
    $macText = implode(':', str_split($mac, 2));
    $first = $places[0]['entry'] ?? null;
@endphp
<div class="panel panel-default">
    <div class="panel-body">
        <form method="get" action="{{ url('plugin/librefdb-history') }}" class="form-inline" style="margin-bottom: 8px">
            <input type="hidden" name="tab" value="mac">
            <input type="hidden" name="range" value="{{ $range }}">
            <input name="mac" value="{{ $macText }}" class="form-control" placeholder="00:11:22:33:44:55" style="width: 220px">
            <button type="submit" class="btn btn-primary"><i class="fa fa-history"></i> {{ $t('story.show') }}</button>
            <span style="margin-left: 12px" class="btn-group btn-group-sm">
                @foreach(\ArK761\LibreFdbHistory\Http\Controllers\HistoryController::STORY_RANGES as $key => $label)
                    <a class="btn {{ $range === (string) $key ? 'btn-primary' : 'btn-default' }}"
                       href="{{ url('plugin/librefdb-history') }}?{{ http_build_query(['tab' => 'mac', 'mac' => $mac, 'range' => $key]) }}">
                        {{ (string) $key === 'all' ? $t('story.all') : ((string) $key === '1' ? '24 h' : $t('stats.days', ['days' => $key])) }}</a>
                @endforeach
            </span>
        </form>

        @if($dbError)
            <div class="alert alert-danger">{{ $dbError }}</div>
        @elseif(strlen($mac) !== 12)
            <p class="text-muted">{{ $t('story.intro') }}</p>
        @elseif(! $places)
            <div class="alert alert-warning">{{ $t('search.nothing') }}</div>
        @else
            <h4 style="margin: 4px 0 10px">
                <code>{{ $macText }}</code>
                @if($first && $first->vendor) <small>{{ $first->vendor }}</small> @endif
            </h4>
            @if($summary)
                <p style="margin: -4px 0 10px">
                    @if($summary['always'])
                        <span class="text-success"><i class="fa fa-circle"></i> {{ $t('story.s_always', ['time' => $summary['online']]) }}</span>
                    @else
                        <span class="text-success"><i class="fa fa-circle"></i> online {{ $summary['online'] }}</span> ·
                        <span class="text-danger"><i class="fa fa-circle"></i> offline {{ $summary['offline'] }}</span>
                    @endif
                    · {{ $summary['places'] }} {{ $t('story.places') }}
                    · {{ $summary['moves'] }} {{ $t('story.s_moves') }}
                    · {{ $summary['drops'] }} {{ $t('story.s_drops') }}
                    · {{ $t('story.s_first') }} {{ $summary['first'] }}
                </p>
            @endif

            <div class="librefdb-story">
                <div class="librefdb-story-row librefdb-story-axis">
                    <div class="librefdb-story-label"></div>
                    <div class="librefdb-story-track" style="background: none; border: 0">
                        @foreach($ticks as $tk)
                            <span style="position: absolute; left: {{ $tk['left'] }}%; transform: translateX(-50%); white-space: nowrap">{{ $tk['label'] }}</span>
                        @endforeach
                    </div>
                    <div class="librefdb-story-state"></div>
                </div>
                @php
                    // markers close to each other (< 1.5 % of the axis) are merged into one with a count
                    $clusters = [];
                    foreach (collect($events)->sortBy('ts') as $ev) {
                        $last = count($clusters) - 1;
                        if ($last >= 0 && $ev['left'] - $clusters[$last]['left'] < 1.5) {
                            $clusters[$last]['items'][] = $ev;
                        } else {
                            $clusters[] = ['left' => $ev['left'], 'items' => [$ev]];
                        }
                    }
                    $icon = ['new' => '★', 'move' => '▲', 'vlan' => '+', 'netbox' => '◆', 'rename' => '●'];
                @endphp
                <div class="librefdb-story-row" style="border-bottom: 0">
                    <div class="librefdb-story-label"><strong>{{ $t('story.events') }}</strong></div>
                    <div class="librefdb-story-track" style="background: none">
                        @foreach($clusters as $c)
                            @php $types = array_unique(array_column($c['items'], 'type')); $type = count($types) === 1 ? $types[0] : 'mixed'; @endphp
                            <span class="librefdb-ev librefdb-ev-{{ $type }}" style="left: {{ $c['left'] }}%"
                                  title="{{ implode("\n", array_map(fn ($i) => $i['time'].'  '.$i['text'], $c['items'])) }}">{{ $icon[$type] ?? '◆' }}@if(count($c['items']) > 1)<sup>{{ count($c['items']) }}</sup>@endif</span>
                        @endforeach
                    </div>
                    <div class="librefdb-story-state"></div>
                </div>
                @foreach($places as $p)
                    @php $e = $p['entry']; $di = $deviceInfo[$e->librenms_device_id] ?? null; @endphp
                    <div class="librefdb-story-row">
                        <div class="librefdb-story-label" title="{{ ($e->device_display ?: ($e->device_sysname ?: $e->device_hostname)).' · '.$e->port_ifname.($e->port_ifalias ? ' · '.$e->port_ifalias : '').' · VLAN '.($e->vlan ?: '—').($e->vlan_name ? ' '.$e->vlan_name : '') }}">
                            <span class="label label-primary" style="font-size: 12px">VLAN {{ $e->vlan ?: '—' }}</span>
                            @if($e->vlan_name)<small class="text-muted">{{ $e->vlan_name }}</small>@endif
                            @if($di && $di['deleted'])<span class="label label-default"><i class="fa fa-trash"></i></span>@endif
                            <br><strong>{{ $e->device_display ?: ($e->device_sysname ?: $e->device_hostname) }}</strong>
                            <span class="text-muted">· {{ $e->port_ifname }}@if($e->port_ifalias) · {{ $e->port_ifalias }}@endif</span>
                        </div>
                        <div class="librefdb-story-track">
                            @foreach($ticks as $tk)<span class="librefdb-grid-line" style="left: {{ $tk['left'] }}%"></span>@endforeach
                            @foreach($p['bars'] as $b)
                                <div class="librefdb-story-bar {{ $b['state'] === 'online' ? 'on' : 'off' }}"
                                     style="left: {{ $b['left'] }}%; width: {{ $b['width'] }}%"
                                     title="{{ $b['state'] === 'online' ? $tipOn : $tipOff }}&#10;{{ $b['from'] }} – {{ $b['to'] ?? $t('story.now') }}&#10;{{ $b['duration'] }}"></div>
                            @endforeach
                        </div>
                        <div class="librefdb-story-state" title="{{ $e->is_online ? $tipOn : $tipOff }}">
                            <i class="fa fa-circle {{ $e->is_online ? 'text-success' : 'text-danger' }}"></i>
                        </div>
                    </div>
                @endforeach
            </div>
            <p class="small text-muted" style="margin-top: 8px">
                <span class="librefdb-legend on"></span> online &nbsp;
                <span class="librefdb-legend off"></span> offline &nbsp;
                <span class="librefdb-legend none"></span> {{ $t('story.not_there') }}
                &nbsp;·&nbsp; {{ $t('story.hint') }}
            </p>

            @if($events)
                <h5 style="margin-top: 16px"><i class="fa fa-list"></i> {{ $t('story.events') }} ({{ count($events) }})</h5>
                <table class="table table-condensed table-striped librefdb-grid" data-grid="story-events" style="max-width: 1000px">
                    <thead><tr><th data-col="time">{{ $t('story.time') }}</th><th data-col="type">{{ $t('story.type') }}</th><th data-col="text">{{ $t('story.what') }}</th></tr></thead>
                    <tbody>
                    @foreach($events as $ev)
                        <tr>
                            <td style="white-space: nowrap">{{ $ev['time'] }}</td>
                            <td style="white-space: nowrap"><span class="librefdb-ev-{{ $ev['type'] }}">{{ $icon[$ev['type']] ?? '◆' }}</span> {{ $t('story.t_'.$ev['type']) }}</td>
                            <td>{{ $ev['text'] }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
        @endif
    </div>
</div>
<style>
    .librefdb-story-row { display: flex; align-items: center; gap: 10px; padding: 5px 0; border-bottom: 1px solid rgba(0,0,0,.06); }
    .librefdb-story-axis { font-size: 11px; color: #888; border-bottom: 0; height: 18px; }
    .librefdb-story-label { flex: 0 0 320px; font-size: 12px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .librefdb-story-track { flex: 1; position: relative; height: 18px; background: rgba(0,0,0,.05); border-radius: 3px; }
    .librefdb-story-state { flex: 0 0 18px; text-align: center; }
    .librefdb-story-bar { position: absolute; top: 0; bottom: 0; border-radius: 2px; cursor: help; }
    .librefdb-story-bar.on, .librefdb-legend.on { background: #5cb85c; }
    .librefdb-story-bar.off, .librefdb-legend.off { background: #d9534f; }
    .librefdb-legend { display: inline-block; width: 14px; height: 10px; border-radius: 2px; vertical-align: middle; }
    .librefdb-legend.none { background: rgba(0,0,0,.08); }
    .librefdb-grid-line { position: absolute; top: -3px; bottom: -3px; width: 1px; background: rgba(0,0,0,.18); z-index: 1; pointer-events: none; }
    .librefdb-ev { position: absolute; top: -1px; transform: translateX(-50%); font-size: 14px; line-height: 18px; cursor: help; }
    .librefdb-ev sup { font-size: 9px; }
    .librefdb-ev-move { color: #337ab7; } .librefdb-ev-netbox { color: #8e44ad; } .librefdb-ev-rename { color: #777; }
    .librefdb-ev-new { color: #f0ad4e; } .librefdb-ev-vlan { color: #31b0d5; font-weight: bold; } .librefdb-ev-mixed { color: #333; }
    @media (max-width: 700px) { .librefdb-story-label { flex-basis: 140px; } }
</style>
