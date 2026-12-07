<!doctype html>
<html><head><meta charset="utf-8"><title>Audit</title>
<style>
    @page { margin: 18mm 14mm; }
    body { font-family: "DejaVu Sans", sans-serif; font-size: 9pt; color: #222; }
    h1 { font-size: 15pt; margin: 0 0 2px; }
    .sub { color: #666; margin-bottom: 10px; }
    .sum { width: 100%; border-collapse: separate; border-spacing: 4px; margin: 6px 0 10px; }
    .sum td { color: #fff; padding: 6px 8px; border-radius: 4px; width: 20%; }
    .sum b { font-size: 16pt; display: block; }
    .all { background: #555; } .red { background: #d9534f; } .late { background: #f0ad4e; } .wait { background: #5bc0de; } .done { background: #5cb85c; }
    table.list { width: 100%; border-collapse: collapse; }
    table.list th { background: #eee; text-align: left; padding: 4px; font-size: 8pt; border-bottom: 1px solid #999; }
    table.list td { padding: 4px; border-bottom: 1px solid #ddd; vertical-align: top; font-size: 8pt; }
    .chip { color: #fff; padding: 1px 5px; border-radius: 3px; font-size: 7pt; white-space: nowrap; }
    .muted { color: #777; }
    .sign { margin-top: 28px; width: 100%; } .sign td { width: 50%; padding-top: 30px; border-top: 1px solid #999; color: #666; }
    .foot { position: fixed; bottom: -10mm; left: 0; right: 0; font-size: 7pt; color: #999; text-align: center; }
</style></head>
<body>
@php
    $r = $iRange;
    $st = ['red' => $t('install.s_red'), 'late' => $t('install.s_late'), 'wait' => $t('install.s_wait'), 'done' => $t('install.s_done')];
    $mac = fn ($h) => strtoupper(implode(':', str_split($h, 2)));
    $dt = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->format('d.m.Y H:i') : '';
    $port = $iSel === 'all' ? null : $iPorts[$iSel];
@endphp
<h1>{{ $t('install.audit_title') }}</h1>
<div class="sub">
    <b>{{ $port ? $port['switch'].' · '.$port['port'] : $t('install.all_ports') }}</b>@if($port && $port['alias']) · {{ $port['alias'] }}@endif<br>
    {{ $t('install.period') }}: <b>{{ $r['a']->format('d.m.Y') }} – {{ $r['b']->format('d.m.Y') }}</b> ·
    {{ $t('install.deadline') }}: {{ $settings['install_deadline'] }} {{ $t('install.days') }} ·
    {{ $t('install.generated') }}: {{ $generated }}@if($user) ({{ $user }})@endif
    @if($port)<br>{{ $t('install.watched') }}: @foreach($port['periods'] as [$f, $to]){{ $f }} – {{ $to ?? $t('install.today') }}@if(! $loop->last), @endif @endforeach @endif
</div>
<table class="sum"><tr>
    <td class="all"><b>{{ $iSum['all'] }}</b>{{ $t('install.new_macs') }}</td>
    @foreach(['done', 'red', 'late', 'wait'] as $s)<td class="{{ $s }}"><b>{{ $iSum[$s] }}</b>{{ $st[$s] }}</td>@endforeach
</tr></table>
<table class="list">
    <thead><tr><th>{{ $t('install.state') }}</th><th>MAC</th>@if(! $port)<th>{{ $t('col.port') }}</th>@endif<th>{{ $t('col.vendor') }}</th><th>{{ $t('install.on_port') }}</th><th>{{ $t('install.where') }}</th><th>NetBox</th></tr></thead>
    <tbody>
    @forelse($iCases as $c)
        <tr>
            <td><span class="chip {{ $c->status }}">{{ $st[$c->status] }}</span><br><span class="muted">{{ ['new' => $t('install.r_new'), 'no_netbox' => $t('install.r_no_netbox'), 'service' => $t('install.r_service')][$c->reason ?? 'new'] ?? '' }}</span></td>
            <td>{{ $mac($c->mac_address) }}</td>
            @if(! $port)<td>{{ $c->port_label }}</td>@endif
            <td>{{ $c->vendor }}</td>
            <td>{{ $dt($c->seen_at) }}<br><span class="muted">{{ $t('install.deadline_short') }} {{ $dt($c->deadline) }}</span></td>
            <td>@if($c->elsewhere_at){{ $c->elsewhere_place }}<br><span class="muted">{{ $dt($c->elsewhere_at) }}@if($c->elsewhere_mac && $c->elsewhere_mac !== $c->mac_address) · {{ $t('install.via') }} {{ $mac($c->elsewhere_mac) }}@endif</span>@else — @endif</td>
            <td>@if($c->netbox_at){{ $c->netbox_name }}<br><span class="muted">{{ $dt($c->netbox_at) }}</span>@else<span style="color: #a94442">{{ $t('netbox.not_in') }}</span><br><span class="muted">{{ ! empty($c->nb_before) ? $t('install.nb_before').': '.$c->nb_before : $t('install.nb_never') }}</span>@endif</td>
        </tr>
    @empty
        <tr><td colspan="7" class="muted">{{ $t('install.no_cases') }}</td></tr>
    @endforelse
    </tbody>
</table>
@if($iService)
    <h3 style="font-size: 11pt; margin: 14px 0 4px">{{ $t('install.service') }} ({{ count($iService) }})</h3>
    <div class="muted" style="margin-bottom: 4px">{{ $t('install.service_help') }}</div>
    <table class="list"><thead><tr><th>MAC</th>@if(! $port)<th>{{ $t('col.port') }}</th>@endif<th>{{ $t('col.vendor') }}</th><th>{{ $t('install.on_port') }}</th><th>{{ $t('install.before') }}</th><th>{{ $t('install.svc_now') }}</th><th>NetBox</th></tr></thead><tbody>
    @foreach($iService as $c)
        <tr><td>{{ $mac($c->mac_address) }}</td>@if(! $port)<td>{{ $c->port_label }}</td>@endif<td>{{ $c->vendor }}</td><td>{{ $dt($c->seen_at) }}</td>
            <td>{{ $c->before }}@if($c->before_at)<br><span class="muted">{{ $t('install.last_there') }} {{ $dt($c->before_at) }}</span>@endif</td><td>@if($c->cur_online)<b style="color: #2e7d32">{{ $t('install.svc_step_back') }}</b><br>{{ $c->cur_place }}<br><span class="muted">{{ $t('install.svc_since') }} {{ $dt($c->cur_at) }}</span>@else{{ $t('install.svc_step_off') }}@if($c->cur_at)<br><span class="muted">{{ $t('install.svc_since') }} {{ $dt($c->cur_at) }}</span>@endif @endif</td>
            <td>{{ $c->nb ?: $t('netbox.not_in') }}</td></tr>
    @endforeach
    </tbody></table>
@endif
<table class="sign"><tr><td>{{ $t('install.sign_made') }}</td><td>{{ $t('install.sign_checked') }}</td></tr></table>
<div class="foot">LibreFDB-History {{ $version }} · {{ $generated }}</div>
</body></html>
