{{-- Top of a printed paper: the company, and on the right the $title and $number. --}}
@php $from = \App\Support\Tenant::institution(); @endphp
<header class="invoice-head">
    <div class="text-sm text-gray-600">
        <p class="text-base font-semibold text-gray-900">{{ $from?->name }}</p>
        @if($from?->address)<p>{{ $from->address }}</p>@endif
        <p>{{ implode(', ', array_filter([$from?->phone, $from?->email])) }}</p>
        <p>{{ implode(', ', array_filter([$from?->bot_license_no ? 'Licence '.$from->bot_license_no : null, $from?->tin_no ? 'TIN '.$from->tin_no : null])) }}</p>
    </div>
    <div class="sm:text-right">
        <h1 class="invoice-title">{{ $title }}</h1>
        <p class="text-sm text-gray-600 mt-1">{{ $number }}</p>
        <button type="button" onclick="window.print()" class="kade-btn kade-btn-primary kade-btn-sm mt-3 no-print"><i class="ph ph-printer"></i> Print</button>
    </div>
</header>
