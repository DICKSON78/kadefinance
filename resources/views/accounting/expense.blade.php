@extends('layouts.app')
@section('title', $expense->description.' - FedhaDesk')
@section('content')
@include('partials.module-tabs', ['module' => 'accounting'])
<x-page-head title="Expense" :subtitle="$expense->expense_date->format('d M Y')" back="Expenses" :backUrl="route('accounting.expenses')">@unless($expense->reversed_at)<x-slot:actions><button type="button" class="kade-btn kade-btn-outline" onclick="askReason('reverseExpense', @js(route('accounting.expenses.reverse', $expense)), @js($expense->description))"><i class="ph ph-arrow-counter-clockwise"></i> Reverse</button></x-slot:actions> @endunless </x-page-head>
<x-hero icon="ph-receipt" :title="$expense->description" :over="$expense->account?->name" :status="$expense->reversed_at ? 'Reversed' : 'In the books'" :tone="$expense->reversed_at ? 'gray' : 'green'" :facts="[['ph-user', $expense->payee], ['ph-calendar', $expense->expense_date->format('d M Y')], ['ph-bank', 'From '.strtolower(str_replace('_', ' ', $expense->payment_method))], ['ph-hash', $expense->reference_no], ['ph-map-pin', $expense->branch?->name]]" />
<x-stat-cards :cards="[
    ['ph-money', 'Amount', 'TZS '.number_format($expense->amount), $expense->vat > 0 ? 'With VAT of '.number_format($expense->vat) : 'No VAT in it'],
    ['ph-hand-coins', 'Handed over', 'TZS '.number_format($expense->handed()), $expense->payee ? 'To '.$expense->payee : 'To whoever was paid'],
    ['ph-scales', 'Tax kept back', 'TZS '.number_format($expense->tax_withheld + $expense->vat_withheld), $expense->withholding ? 'At '.$expense->withholding_rate.'%' : 'None on this one'],
    ['ph-chart-line-up', 'Counts as a cost', 'TZS '.number_format($expense->costAmount()), $expense->spread_months > 1 ? 'Over '.$expense->spread_months.' months' : 'In '.$expense->expense_date->format('F Y')],
]" />
@if($expense->reversed_at)<div class="notice notice-warning mb-4"><i class="ph ph-arrow-counter-clockwise"></i><span>Reversed on {{ $expense->reversed_at->format('d M Y') }}: {{ $expense->reversal_reason }}</span></div>@endif
<div class="grid lg:grid-cols-2 gap-4 items-start">
    <div class="space-y-4">
        @include('accounting._cost_facts', ['of' => $expense])
        @if($taxes->isNotEmpty())<x-section icon="ph-certificate" title="Certificates">@foreach($taxes as $tax)<div class="py-2 flex items-center justify-between gap-3 text-sm"><span>{{ $tax->number() }}, TZS {{ number_format($tax->amount) }}</span>@include('accounting._certificate', ['row' => $tax])</div>@endforeach</x-section>@endif
    </div>
    <div class="space-y-4">
        @include('partials.documents', ['kind' => 'expense', 'owner' => $expense, 'types' => \App\Models\Document::COST_TYPES, 'canAdd' => true, 'canDelete' => true, 'title' => 'Receipts and papers'])
        <x-section icon="ph-clock-counter-clockwise" title="Written by"><x-show-row icon="ph-user" label="Who" :value="$expense->creator?->name ?? 'The system'" /><x-show-row icon="ph-clock" label="When" :value="$expense->created_at->format('d M Y H:i')" />@if($expense->journal_id)<a class="kade-btn kade-btn-outline kade-btn-sm mt-3" href="{{ route('accounting.journals.show', $expense->journal_id) }}"><i class="ph ph-notebook"></i> See the journal</a>@endif</x-section>
    </div>
</div>
<x-reason-form id="reverseExpense" title="Reverse expense" />
@endsection
