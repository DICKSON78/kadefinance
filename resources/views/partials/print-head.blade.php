{{-- The top and the foot of any page that is printed, in the look of the PDFs. A page that is itself a paper has its own. --}}
<div class="print-top" aria-hidden="true">
    <div>
        @include('partials.paper-mark', ['of' => $tenant])
        <p class="print-name">{{ $tenant?->name ?? 'All institutions' }}</p>
        <p>{{ $tenant?->address }}</p>
        <p>{{ implode(' · ', array_filter([$tenant?->phone, $tenant?->email])) }}</p>
    </div>
    <div class="print-title"><p>{{ trim(Str::beforeLast(html_entity_decode($__env->yieldContent('title', 'FedhaDesk'), ENT_QUOTES), ' - ')) }}</p><b class="print-about"></b>{{ now()->format('d M Y, H:i') }}</div>
</div>
{{-- The foot stands in the margin of every page, with its number. --}}
@php $foot = preg_replace('/[^\pL\pN .,&+\-:·@]/u', '', implode(' · ', array_filter([$tenant?->name, $tenant?->phone, 'Printed '.now()->format('d M Y, H:i'), 'FedhaDesk']))); @endphp
<style>@@page{@@bottom-center{content:"{!! $foot !!} · Page " counter(page);font:6.6pt Poppins,sans-serif;color:#555;border-top:.25mm solid #bbb;padding-top:2mm;vertical-align:top}}</style>
