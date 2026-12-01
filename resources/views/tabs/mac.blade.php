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
                <small class="text-muted">· {{ count($places) }} {{ $t('story.places') }}</small>
            </h4>

            <div class="librefdb-story">
                <div class="librefdb-story-row librefdb-story-axis">
                    <div class="librefdb-story-label"></div>
                    <div class="librefdb-story-track" style="background: none; border: 0">
                        <span style="position: absolute; left: 0">{{ $from->format('d.m.Y H:i') }}</span>
                        <span style="position: absolute; left: 50%; transform: translateX(-50%)">{{ $from->copy()->addSeconds(intdiv($to->getTimestamp() - $from->getTimestamp(), 2))->format('d.m.Y H:i') }}</span>
                        <span style="position: absolute; right: 0">{{ $to->format('d.m.Y H:i') }}</span>
                    </div>
                    <div class="librefdb-story-state"></div>
                </div>
                @foreach($places as $p)
                    @php $e = $p['entry']; $di = $deviceInfo[$e->librenms_device_id] ?? null; @endphp
                    <div class="librefdb-story-row">
                        <div class="librefdb-story-label">
                            <strong>{{ $e->device_display ?: ($e->device_sysname ?: $e->device_hostname) }}</strong>
                            @if($di && $di['deleted'])<span class="label label-default"><i class="fa fa-trash"></i></span>@endif
                            <br><span class="text-muted">{{ $e->port_ifname }}@if($e->port_ifalias) · {{ $e->port_ifalias }}@endif · VLAN {{ $e->vlan ?: '—' }}@if($e->vlan_name) {{ $e->vlan_name }}@endif</span>
                        </div>
                        <div class="librefdb-story-track">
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
        @endif
    </div>
</div>
<style>
    .librefdb-story-row { display: flex; align-items: center; gap: 10px; padding: 5px 0; border-bottom: 1px solid rgba(0,0,0,.06); }
    .librefdb-story-axis { font-size: 11px; color: #888; border-bottom: 0; height: 18px; }
    .librefdb-story-label { flex: 0 0 280px; font-size: 12px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .librefdb-story-track { flex: 1; position: relative; height: 18px; background: rgba(0,0,0,.05); border-radius: 3px; }
    .librefdb-story-state { flex: 0 0 18px; text-align: center; }
    .librefdb-story-bar { position: absolute; top: 0; bottom: 0; border-radius: 2px; cursor: help; }
    .librefdb-story-bar.on, .librefdb-legend.on { background: #5cb85c; }
    .librefdb-story-bar.off, .librefdb-legend.off { background: #d9534f; }
    .librefdb-legend { display: inline-block; width: 14px; height: 10px; border-radius: 2px; vertical-align: middle; }
    .librefdb-legend.none { background: rgba(0,0,0,.08); }
    @media (max-width: 700px) { .librefdb-story-label { flex-basis: 140px; } }
</style>
