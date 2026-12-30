{{-- The logo at the top of a paper: the institution's own ($of), else FedhaDesk. --}}
@php $logo = $of ? \App\Support\Pictures::data(\App\Services\Stamp::letterhead((int) $of->id)['logo']) : null; @endphp
@if($logo)<img src="{{ $logo }}" alt="" class="h-12 w-auto mb-3">@else<p class="invoice-mark"><img src="/images/mark.svg" alt="" width="36" height="36">FedhaDesk</p>@endif
