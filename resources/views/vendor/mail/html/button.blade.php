@props([
    'url',
    'color' => 'primary',
    'align' => 'center',
])
@php
    // The brand colour replaces the theme's primary button; success and error keep their own.
    $brandColor = $color === 'primary' ? \App\Support\MailBrand::resolve()['color'] : null;
@endphp
<table class="action" align="{{ $align }}" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="{{ $align }}">
<table width="100%" border="0" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="{{ $align }}">
<table border="0" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td>
<a href="{{ $url }}" class="button button-{{ $color }}" @if ($brandColor) style="background-color: {{ $brandColor }}; border-color: {{ $brandColor }};" @endif target="_blank" rel="noopener">{!! $slot !!}</a>
</td>
</tr>
</table>
</td>
</tr>
</table>
</td>
</tr>
</table>
