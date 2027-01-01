@extends('portal.layout')
@section('title', $group->name)
@section('content')
@php $fines = $book['fines']->where('status', 'Open'); $open = $book['loans']->where('status', 'Open'); $value = (float) $group->config['share_value']; @endphp
<a href="{{ route('portal.home', $institution->code) }}" class="text-sm inline-flex items-center gap-1 mb-3"><i class="ph ph-arrow-left"></i> {{ __('Back') }}</a>
<h1 class="text-2xl font-semibold">{{ $group->name }}</h1><p class="text-gray-600 mb-5">{{ $member->member_no }}</p>
<section class="card p-5 mb-4 text-sm space-y-2">
    <div class="flex justify-between gap-3"><span>{{ __('Your shares') }}</span><strong class="tabular-nums">{{ $value > 0 ? number_format($member->share_capital / $value).', ' : '' }}TZS {{ number_format($member->share_capital) }}</strong></div>
    <div class="flex justify-between gap-3"><span>{{ __('Social fund you paid') }}</span><strong class="tabular-nums">TZS {{ number_format($book['totals']['social']) }}</strong></div>
    @if($fines->isNotEmpty())<div class="flex justify-between gap-3"><span>{{ __('Fines not paid') }}</span><strong class="tabular-nums text-red-700">TZS {{ number_format($fines->sum(fn ($fine) => $fine->owed())) }}</strong></div>@endif
    @if($next)<div class="flex justify-between gap-3"><span>{{ __('Next meeting') }}</span><strong>{{ $next->format('d/m/Y') }}{{ $group->config['meeting_time'] ? ', '.$group->config['meeting_time'] : '' }}</strong></div>@endif
    @if($next && $group->config['meeting_place'])<div class="flex justify-between gap-3"><span>{{ __('Place') }}</span><strong class="text-right">{{ $group->config['meeting_place'] }}</strong></div>@endif
</section>
@foreach($open as $loan)<section class="card p-5 mb-4 text-sm"><h2 class="font-semibold text-base mb-2">{{ __('Loan') }} {{ $loan->loan_no }}</h2>
    <div class="flex justify-between gap-3 py-1"><span>{{ __('You owe') }}</span><strong class="tabular-nums">TZS {{ number_format($loan->balance) }}</strong></div>
    @if($loan->arrears > 0)<div class="flex justify-between gap-3 py-1"><span>{{ __('Late') }}</span><strong class="tabular-nums text-red-700">TZS {{ number_format($loan->arrears) }}</strong></div>@endif
    <div class="flex justify-between gap-3 py-1"><span>{{ __('Each week') }}</span><strong class="tabular-nums">TZS {{ number_format($loan->weekly_installment) }}</strong></div>
    <div class="flex justify-between gap-3 py-1"><span>{{ __('Last day') }}</span><strong>{{ $loan->due_at?->format('d/m/Y') }}</strong></div>
    @if($canPay && $loan->balance >= 500)<form method="POST" action="{{ route('portal.group.pay', [$institution->code, $member->id, $loan->id]) }}" class="mt-3 pt-4 border-t border-gray-100 flex flex-wrap items-end gap-3">@csrf<x-field :label="__('Amount (TZS)')" name="amount" required><x-form.input type="number" id="amount{{ $loan->id }}" name="amount" min="500" max="{{ floor($loan->balance) }}" step="1" inputmode="numeric" value="{{ old('amount', max(500, min(floor($loan->balance), ceil($loan->arrears + $loan->weekly_installment)))) }}" required /></x-field><button type="submit" class="kade-btn kade-btn-primary">{{ __('Pay by phone') }}</button></form>@endif
</section>@endforeach
<section class="card"><div class="card-header flex-wrap gap-2"><h2 class="font-semibold">{{ __('Your passbook') }}</h2>
    @if(count($book['cycles']) > 1)<form method="GET"><x-form.select name="cycle" onchange="this.form.submit()" :aria-label="__('Cycle')">@foreach($book['cycles'] as $one)<option value="{{ $one }}" @selected($one === $book['cycle'])>{{ __('Cycle :no', ['no' => $one]) }}</option>@endforeach</x-form.select></form>@endif</div>
    <ul class="divide-y divide-gray-100 text-sm">@forelse($book['rows'] as $row)<li class="flex justify-between gap-3 px-5 py-3"><span class="min-w-0">{{ __($row['what'], ['name' => $row['name']]) }}<span class="block text-xs text-gray-600">{{ $row['day']->format('d/m/Y') }}</span></span><span class="tabular-nums whitespace-nowrap font-medium {{ $row['out'] > 0 ? 'text-green-800' : '' }}">{{ $row['in'] > 0 ? number_format($row['in']) : ($row['out'] > 0 ? __('You received :amount', ['amount' => number_format($row['out'])]) : '') }}</span></li>@empty<li class="px-5 py-6 text-gray-600">{{ __('Nothing was written in this cycle.') }}</li>@endforelse</ul>
    @if($book['shareOut'])<p class="px-5 py-4 text-sm border-t border-gray-100">{{ __('The cycle ended on :date and you were paid :amount.', ['date' => $book['shareOut']->shareOut->shared_on->format('d/m/Y'), 'amount' => 'TZS '.number_format((float) $book['shareOut']->paid + (float) $book['shareOut']->social)]) }}</p>@endif
</section>
<p class="text-sm text-gray-600 mt-4">{{ __('If something is wrong, tell the secretary of your group.') }}</p>
@endsection
