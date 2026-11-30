@php($t = fn ($k, $r = []) => \ArK761\LibreFdbHistory\Support\T::get($k, $r))
@extends('layouts.librenmsv1')

@section('title', 'LibreFDB-History')

@section('content')
<div class="container-fluid">
    <div class="row">
        <div class="col-md-12">
            <h3 style="margin-top: 0">
                <i class="fa fa-history"></i> LibreFDB-History
                <small>v{{ $version }}</small>
            </h3>

            <p class="text-muted small" style="margin: -5px 0 10px">
                <i class="fa fa-refresh"></i> {{ $t('header.next_sync') }}:
                @if($nextSync)
                    <strong>{{ $nextSync->format('H:i') }}</strong>
                    ({{ $t('header.in_minutes', ['minutes' => max(0, (int) ceil(now()->diffInSeconds($nextSync, false) / 60))]) }})
                @else
                    ?
                @endif
                @if($headerRun)
                    &nbsp;·&nbsp; {{ $t('header.last_sync') }}:
                    {{ \Illuminate\Support\Carbon::parse($headerRun->started_at)->format('H:i') }}
                    @if($headerRun->finished_at)
                        , {{ \Illuminate\Support\Carbon::parse($headerRun->started_at)->diffInSeconds(\Illuminate\Support\Carbon::parse($headerRun->finished_at), true) }} s
                    @endif
                    <span class="label label-{{ $headerRun->status === 'ok' ? 'success' : ($headerRun->status === 'error' ? 'danger' : 'info') }}">{{ $headerRun->status }}</span>
                @endif
            </p>

            <ul class="nav nav-tabs" style="margin-bottom: 15px">
                @foreach($tabs as $name => $icon)
                    <li role="presentation" class="{{ $tab === $name ? 'active' : '' }}">
                        <a href="{{ url('plugin/librefdb-history') }}?tab={{ $name }}">
                            <i class="fa {{ $icon }} fa-fw"></i> {{ $t('tab.'.$name) }}
                        </a>
                    </li>
                @endforeach
            </ul>

            @include('librefdb-history::tabs.'.$tab)
        </div>
    </div>
</div>
@endsection
