@props(['title', 'period'])
{{-- An accounting report as a document: the institution, the report and its dates, then the figures. --}}
@php $institution = \App\Support\Tenant::institution(); @endphp
<article class="invoice">
    <header class="invoice-head">
        <div class="text-sm text-gray-600">
            @include('partials.paper-mark', ['of' => $institution])
            <p class="text-base font-semibold text-gray-900">{{ $institution?->name ?? 'All institutions' }}</p>
            @if($institution?->address)<p>{{ $institution->address }}</p>@endif
            <p>{{ implode(', ', array_filter([$institution?->phone, $institution?->email])) }}</p>
        </div>
        <div class="sm:text-right">
            <h2 class="invoice-title">{{ $title }}</h2>
            <p class="text-sm text-gray-600 mt-1">{{ $period }}</p>
            <div class="flex flex-wrap sm:justify-end gap-2 mt-3 no-print">
                {{ $actions ?? '' }}
                <button type="button" onclick="window.print()" class="kade-btn kade-btn-outline kade-btn-sm"><i class="ph ph-printer"></i> Print</button>
            </div>
        </div>
    </header>
    <div class="overflow-x-auto">{{ $slot }}</div>
    @isset($footer)
        <footer class="px-5 sm:px-7 py-5 text-sm text-gray-600">{{ $footer }}</footer>
    @endisset
</article>
