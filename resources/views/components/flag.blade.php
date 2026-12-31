@props(['currency'])
{{-- The flag of a currency, beside its code. The pictures are flag-icons (MIT, see public/images/flags/LICENSE). --}}
@if(isset(config('currencies')[$currency]) || $currency === 'TZS')<img {{ $attributes->class('flag') }} src="{{ asset('images/flags/'.strtolower(substr($currency, 0, 2)).'.svg') }}" alt="" width="24" height="24">@endif
