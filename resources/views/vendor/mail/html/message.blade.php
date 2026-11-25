@php($brand = \App\Support\MailBrand::resolve())
<x-mail::layout>
{{-- Header --}}
<x-slot:header>
<x-mail::header :url="$brand['url']" :color="$brand['color']" :logo="$brand['logo_url']">
{{ $brand['name'] }}
</x-mail::header>
</x-slot:header>

{{-- Body --}}
{!! $slot !!}

{{-- Subcopy --}}
@isset($subcopy)
<x-slot:subcopy>
<x-mail::subcopy>
{!! $subcopy !!}
</x-mail::subcopy>
</x-slot:subcopy>
@endisset

{{-- Footer --}}
<x-slot:footer>
<x-mail::footer>
**{{ $brand['name'] }}**
@if ($brand['address'])
<br>{{ $brand['address'] }}
@endif
@if ($brand['email'] || $brand['phone'])
<br>{{ implode(' | ', array_filter([$brand['email'], $brand['phone']])) }}
@endif

© {{ date('Y') }} {{ $brand['name'] }}. {{ __('All rights reserved.') }}
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
