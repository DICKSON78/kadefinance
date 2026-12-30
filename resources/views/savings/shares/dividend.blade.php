@extends('layouts.app')
@section('title', 'Dividend - FedhaDesk')
@section('content')
@php $draft = $dividend->status === 'Draft'; @endphp
<x-page-head title="Dividend" :subtitle="e($dividend->product->name).', '.$dividend->starts_on->format('d M Y').' to '.$dividend->ends_on->format('d M Y')" back="1" :backUrl="route('savings.dividends')"><x-slot:actions>
    <a href="{{ route('savings.dividends.show', ['dividend' => $dividend, 'export' => 'csv']) }}" class="kade-btn kade-btn-outline"><i class="ph ph-download-simple"></i> Download</a>
    @if($draft)@can('shares.setup')<form method="POST" action="{{ route('savings.dividends.destroy', $dividend) }}" data-confirm="Remove this draft?">@csrf @method('DELETE')<button class="kade-btn kade-btn-outline"><i class="ph ph-trash"></i> Remove</button></form><form method="POST" action="{{ route('savings.dividends.approve', $dividend) }}" data-confirm="Approve TZS {{ number_format($dividend->amount) }}? Members with a savings account are paid at once.">@csrf<button class="kade-btn kade-btn-primary"><i class="ph ph-check"></i> Approve and pay</button></form>@endcan @endif
</x-slot:actions></x-page-head>
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <x-stat-card icon="ph-hand-coins" label="Shared out" :value="'TZS '.number_format($dividend->amount)" :hint2="$dividend->starts_on->format('d M Y').' to '.$dividend->ends_on->format('d M Y')" />
    <x-stat-card icon="ph-users-three" label="Members" :value="number_format($lines->total())" hint2="Who held shares then" />
    <x-stat-card icon="ph-scales" label="Tax kept back" :value="'TZS '.number_format($totals['tax'])" :hint2="\App\Support\Money::share($totals['tax'], $dividend->amount, 'of the dividend')" />
    <x-stat-card icon="ph-clock" label="Not paid yet" :value="'TZS '.number_format($totals['waiting'])" :hint2="\App\Support\Money::share($totals['waiting'], $dividend->amount, 'of the dividend')" />
</div>
<section class="card"><x-list-tools :rows="$lines" /><div class="overflow-x-auto"><table class="kade-table"><thead><tr><th>Member</th><th class="text-right">Shares times days</th><th class="text-right">Dividend</th><th class="text-right">Tax</th><th class="text-right">To pay</th><th>Paid</th></tr></thead><tbody>
    @foreach($lines as $line)<tr><td><a class="font-medium hover:underline" href="{{ route('savings.shares.show', $line->share_account_id) }}">{{ $line->account?->client?->full_name ?? 'Member of another branch' }}</a></td><td class="text-right tabular-nums">{{ number_format($line->share_days) }}</td><td class="text-right tabular-nums">{{ number_format($line->amount) }}</td><td class="text-right tabular-nums">{{ number_format($line->tax) }}</td><td class="text-right tabular-nums">{{ number_format($line->net()) }}</td>
        <td>@if($line->paid_on){{ $line->paid_on->format('d M Y') }}@elseif($draft)Not approved yet @else @can('savings.transact')<form method="POST" action="{{ route('savings.dividends.pay', $line) }}" class="flex gap-2">@csrf<select name="payment_method" class="kade-input !w-auto !py-1 text-sm" aria-label="Pay with">@foreach(\App\Http\Controllers\ShareController::METHODS as $value => $label)@if($value !== 'Savings' || $line->account?->savingsAccount)<option value="{{ $value }}">{{ $label }}</option>@endif @endforeach</select><button class="kade-btn kade-btn-primary kade-btn-xs">Pay</button></form>@endcan @endif</td></tr>@endforeach
</tbody></table></div></section>
<div class="mt-4">{{ $lines->links() }}</div>
@endsection
