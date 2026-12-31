@extends('layouts.app')

@section('title', 'Decision on ' . $loan->loan_no)

@php $icons = ['Loan' => 'ph-money-wavy', 'Borrower' => 'ph-user', 'Money each month' => 'ph-wallet', 'Debts and record with us' => 'ph-clock-counter-clockwise', 'Credit bureau' => 'ph-magnifying-glass', 'Security' => 'ph-shield-check', 'Borrows together with' => 'ph-users', 'Who decided' => 'ph-signature']; @endphp

@section('content')
<x-page-head :title="$decision->outcome === 'Approved' ? 'Why this loan was approved' : 'Why this loan was refused'" :subtitle="$loan->loan_no.', '.$loan->client?->full_name" :backUrl="route('loans.show', $loan)">
    <x-slot:actions><a href="{{ route('loans.decision.pdf', [$loan, $decision]) }}" data-look="pdf" data-look-url="{{ route('loans.decision.pdf', [$loan, $decision]) }}" data-look-name="Decision on {{ $loan->loan_no }}" class="kade-btn kade-btn-primary"><i class="ph ph-file-pdf"></i> Download</a></x-slot:actions>
</x-page-head>

@if($decision->isUntouched())
    <div class="notice notice-info mb-4"><span>This is what was known on <strong>{{ $decision->decided_at->format('d M Y, H:i') }}</strong>. It stays as it was, whatever changes on the loan or the borrower later.</span></div>
@else
    <div class="notice notice-danger mb-4" role="alert"><span><strong>This record was changed after the decision.</strong> Do not rely on it. Ask who has access to the database.</span></div>
@endif

<div class="grid grid-cols-2 xl:grid-cols-4 gap-4 mb-5">
    <x-stat-card icon="ph-seal-check" :label="$decision->outcome" :value="'TZS '.number_format($decision->amount)" :hint2="$decision->decided_at->format('d M Y, H:i')" />
    <x-stat-card icon="ph-user-circle" label="Decided by" :value="$decision->decided_by_name" :hint2="$decision->decided_as ?: 'Role not known'" />
    <x-stat-card icon="ph-gauge" label="Score" :value="$facts['score']['score'] ?? 'None'" :hint2="$facts['score']['rating'] ?? 'Not worked out'" />
    <x-stat-card icon="ph-warning" label="Warnings" :value="count($facts['warnings'])" :hint2="count($facts['rules']).' own rules looked at'" />
</div>

@if($decision->note)<p class="card p-4 mb-4 text-sm"><strong>{{ $decision->outcome === 'Approved' ? 'Note' : 'Reason' }}:</strong> {{ $decision->note }}</p>@endif
@if($facts['warnings'])
    <section class="card p-5 mb-4"><h2 class="font-semibold mb-2">{{ $decision->outcome === 'Approved' ? 'Approved in spite of' : 'What stood in the way' }}</h2><ul class="list-disc pl-5 space-y-1 text-sm text-gray-700">@foreach($facts['warnings'] as $warning)<li>{{ $warning }}</li>@endforeach</ul></section>
@endif

<div class="columns-1 lg:columns-2 gap-4">
    @foreach($facts['groups'] as $title => $rows)
        <div class="break-inside-avoid mb-4"><x-section :icon="$icons[$title] ?? 'ph-list'" :title="$title"><dl class="text-sm divide-y divide-[#EDF0F9]">@foreach($rows as [$label, $value])<div class="flex justify-between gap-4 py-2"><dt class="text-gray-600 shrink-0 max-w-[45%]">{{ $label }}</dt><dd class="font-medium text-right break-words min-w-0">{{ $value }}</dd></div>@endforeach</dl></x-section></div>
    @endforeach
</div>

@if($facts['score'])
    <section class="card mb-4"><div class="card-header"><h2 class="font-semibold">How the score was made</h2></div>
        <div class="overflow-x-auto"><table class="kade-table" data-plain><thead><tr><th>Part</th><th class="whitespace-nowrap">Points</th><th>Why</th></tr></thead><tbody>@foreach($facts['score']['parts'] as $part)<tr><td class="font-medium">{{ $part['label'] }}</td><td class="tabular-nums whitespace-nowrap">{{ $part['points'] }}</td><td class="min-w-60">{{ $part['detail'] }}</td></tr>@endforeach</tbody></table></div>
        <p class="px-5 py-3 text-sm text-gray-600">{{ implode(' ', [...$facts['score']['flags'], 'Advice: '.$facts['score']['advice']]) }}</p></section>
@endif

@if($facts['rules'])
    <section class="card mb-4"><div class="card-header"><h2 class="font-semibold">Own rules on that day</h2></div>
        <div class="overflow-x-auto"><table class="kade-table" data-plain><thead><tr><th>Rule</th><th>Asks whether</th><th>Found</th><th>What followed</th></tr></thead><tbody>@foreach($facts['rules'] as $rule)<tr><td class="font-medium">{{ $rule['name'] }}</td><td class="min-w-48">{{ $rule['asks'] }}</td><td class="tabular-nums whitespace-nowrap">{{ $rule['found'] }}</td><td>{{ $rule['result'] }}</td></tr>@endforeach</tbody></table></div></section>
@endif
@endsection
