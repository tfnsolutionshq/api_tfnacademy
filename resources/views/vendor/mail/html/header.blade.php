@props(['url', 'color', 'logo' => null])
<tr>
<td class="header" style="background-color: {{ $color }};">
<a href="{{ $url }}" style="display: inline-block; color: #ffffff;">
@if ($logo)
<img src="{{ $logo }}" class="logo" alt="{{ trim($slot) }}" style="height: auto; max-height: 56px; width: auto; max-width: 220px;">
@else
{!! $slot !!}
@endif
</a>
</td>
</tr>
