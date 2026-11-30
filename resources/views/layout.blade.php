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
