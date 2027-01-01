{{-- Top of a paper on the screen: the institution, and on the right the $title, the $number and a way to print ($pdf when it has a PDF). --}}
@php $from ??= \App\Support\Tenant::institution(); @endphp
<header class="invoice-head">
    <div class="text-sm text-gray-600">
        @include('partials.paper-mark', ['of' => $from])
        <p class="text-base font-semibold text-gray-900">{{ $from?->name }}</p>
        @if($from?->address)<p>{{ $from->address }}</p>@endif
        <p>{{ implode(', ', array_filter([$from?->phone, $from?->email])) }}</p>
        <p>{{ implode(', ', array_filter([$from?->bot_license_no ? 'Licence '.$from->bot_license_no : null, $from?->tin_no ? 'TIN '.$from->tin_no : null])) }}</p>
    </div>
    <div class="sm:text-right">
        <h2 class="invoice-title">{{ $title }}</h2>
        <p class="text-sm text-gray-600 mt-1">{{ $number }}</p>
        @isset($pdf)<a href="{{ $pdf }}" data-look="pdf" data-look-url="{{ $pdf }}" data-look-name="{{ $title }}, {{ $number }}" @isset($language) data-look-language="{{ $language }}" @endisset class="kade-btn kade-btn-primary kade-btn-sm mt-3 no-print"><i class="ph ph-file-pdf"></i> PDF</a>
        @else<button type="button" onclick="window.print()" class="kade-btn kade-btn-primary kade-btn-sm mt-3 no-print"><i class="ph ph-printer"></i> Print</button>@endisset
    </div>
</header>
