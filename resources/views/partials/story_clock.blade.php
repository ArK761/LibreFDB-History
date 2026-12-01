{{-- Circular view of a MAC story: 24-hour dial (share of time online per hour) + pie of online time per place --}}
@php
    $cx = 130; $cy = 130;
    $pt = fn ($r, $deg) => [round($cx + $r * cos(deg2rad($deg - 90)), 2), round($cy + $r * sin(deg2rad($deg - 90)), 2)];
    $sector = function ($r1, $r2, $a1, $a2) use ($pt) {
        $large = ($a2 - $a1) > 180 ? 1 : 0;
        [$x1, $y1] = $pt($r2, $a1); [$x2, $y2] = $pt($r2, $a2); [$x3, $y3] = $pt($r1, $a2); [$x4, $y4] = $pt($r1, $a1);
        return "M$x1 $y1 A$r2 $r2 0 $large 1 $x2 $y2 L$x3 $y3 A$r1 $r1 0 $large 0 $x4 $y4 Z";
    };
    $hours = $clock['hours'] ?? [];
    $known = array_filter($hours, fn ($v) => $v !== null);
    $palette = ['#337ab7', '#5cb85c', '#f0ad4e', '#8e44ad', '#31b0d5', '#d9534f', '#16a085', '#7f8c8d'];
    $cplaces = $clock['places'] ?? [];
@endphp
<div id="librefdb-view-clock" style="display: none; margin-top: 8px">
    <div style="display: flex; flex-wrap: wrap; gap: 30px; align-items: flex-start">
        <div style="text-align: center">
            <div class="small text-muted" style="margin-bottom: 4px">{{ $t('story.clock_title') }}</div>
            <svg viewBox="0 0 260 260" width="260" height="260" role="img" aria-label="{{ $t('story.clock_title') }}">
                @for($h = 0; $h < 24; $h++)
                    @php
                        $v = $hours[$h] ?? null;
                        $fill = $v === null ? 'rgba(0,0,0,.06)' : 'color-mix(in srgb, #5cb85c '.$v.'%, #f2c4c3)';
                    @endphp
                    <path d="{{ $sector(62, 108, $h * 15 + 0.6, ($h + 1) * 15 - 0.6) }}" fill="{{ $fill }}" style="cursor: help">
                        <title>{{ sprintf('%02d:00 – %02d:00', $h, ($h + 1) % 24) }}: {{ $v === null ? $t('story.nodata') : $v.' % online' }}</title>
                    </path>
                @endfor
                @foreach([0, 3, 6, 9, 12, 15, 18, 21] as $h)
                    @php [$x, $y] = $pt(121, $h * 15); @endphp
                    <text x="{{ $x }}" y="{{ $y }}" text-anchor="middle" dominant-baseline="central" font-size="11" fill="#888">{{ sprintf('%02d', $h) }}</text>
                @endforeach
                <text x="130" y="122" text-anchor="middle" font-size="22" font-weight="bold" fill="#3c763d">{{ $periods['online_pct'] ?? 0 }} %</text>
                <text x="130" y="144" text-anchor="middle" font-size="11" fill="#888">online</text>
            </svg>
            <div class="small text-muted">
                <span class="librefdb-legend" style="background: #f2c4c3"></span> 0 %
                <span class="librefdb-legend" style="background: color-mix(in srgb, #5cb85c 50%, #f2c4c3)"></span> 50 %
                <span class="librefdb-legend on"></span> 100 % {{ $t('story.clock_legend') }}
            </div>
        </div>
        <div>
            <div class="small text-muted" style="margin-bottom: 4px">{{ $t('story.pie_title') }}</div>
            @if($cplaces)
                <div style="display: flex; gap: 16px; align-items: center; flex-wrap: wrap">
                    <svg viewBox="0 0 260 260" width="180" height="180" role="img" aria-label="{{ $t('story.pie_title') }}">
                        @if(count($cplaces) === 1)
                            <circle cx="130" cy="130" r="108" fill="{{ $palette[0] }}"><title>{{ $cplaces[0]['label'] }}: 100 %</title></circle>
                        @else
                            @php $acc = 0; @endphp
                            @foreach($cplaces as $i => $pl)
                                @php $a1 = $acc * 3.6; $acc += $pl['pct']; $a2 = min(360, $acc * 3.6); @endphp
                                @if($a2 - $a1 > 0.2)
                                    <path d="{{ $sector(0.01, 108, $a1, $a2) }}" fill="{{ $palette[$i % count($palette)] }}" stroke="#fff" stroke-width="1.5"><title>{{ $pl['label'] }}: {{ $pl['pct'] }} % ({{ $pl['duration'] }})</title></path>
                                @endif
                            @endforeach
                        @endif
                    </svg>
                    <table class="table table-condensed small" style="width: auto; margin: 0">
                        @foreach($cplaces as $i => $pl)
                            <tr><td><span class="librefdb-legend" style="background: {{ $palette[$i % count($palette)] }}"></span></td>
                                <td>{{ $pl['label'] }}</td><td class="text-right"><strong>{{ $pl['pct'] }} %</strong></td><td class="text-muted">{{ $pl['duration'] }}</td></tr>
                        @endforeach
                    </table>
                </div>
            @else
                <p class="text-muted">{{ $t('story.pie_none') }}</p>
            @endif
        </div>
    </div>
</div>
