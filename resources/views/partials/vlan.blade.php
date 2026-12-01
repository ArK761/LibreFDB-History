{{-- VLAN ID + name (from NetBox when enabled: name link + group; LibreNMS name in the tooltip) --}}
<span @if(! empty($v->vlan_name_lnms) && $v->vlan_name_lnms !== $v->vlan_name) title="LibreNMS: {{ $v->vlan_name_lnms }}" @endif>{{ $v->vlan ?: '' }}</span>
@if(! empty($v->vlan_url))<a href="{{ $v->vlan_url }}" target="_blank" rel="noopener"><small>{{ $v->vlan_name }}</small></a>
@elseif($v->vlan_name)<small class="text-muted">{{ $v->vlan_name }}</small>@endif
@if(! empty($v->vlan_group))<small class="text-muted">· {{ $v->vlan_group }}</small>@endif
@if(! empty($v->vlan_note))<i class="fa fa-exclamation-triangle text-warning" style="cursor: help" title="NetBox VLAN: {{ \ArK761\LibreFdbHistory\Support\T::get('netbox.vlan_'.$v->vlan_note) }}"></i>@endif
