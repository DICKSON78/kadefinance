@extends('layouts.app')

@section('title', 'Statement ' . $account->account_no . ' - FedhaDesk')

@section('content')
<x-page-head title="Account statement" subtitle="{{ $account->account_no }}" back="1" backUrl="{{ route('savings.show', $account) }}"><x-slot:actions><button type="button" class="kade-btn kade-btn-outline" data-look="pdf" data-look-url="{{ request()->fullUrlWithQuery(['pdf' => 1]) }}" data-look-name="Statement {{ $account->account_no }}"><i class="ph ph-file-pdf"></i> PDF</button></x-slot:actions></x-page-head>

<x-period-filter :period="$period" route="savings.transactions" :params="['account' => $account]" />

<x-statement title="Savings statement" :period="$period->label()">
    <div class="grid sm:grid-cols-2 gap-6 px-5 sm:px-7 pb-6">
        <div class="text-sm"><p class="text-gray-500 mb-1">For</p><p class="text-base font-semibold">{{ $account->ownerName() }}</p><p class="text-gray-600">{{ $account->client?->phone }}</p></div>
        <dl class="grid grid-cols-[auto_1fr] gap-x-6 gap-y-1.5 sm:justify-self-end">
            <dt>Account</dt><dd>{{ $account->account_no }}</dd>
            <dt>Product</dt><dd>{{ $account->product?->name }}</dd>
            <dt>Status</dt><dd>{{ $account->status }}</dd>
        </dl>
    </div>
    <table class="invoice-lines">
        <thead><tr><th>Date</th><th>What</th><th>Reference</th><th class="num">In</th><th class="num">Out</th><th class="num">Balance</th></tr></thead>
        <tbody>
            <tr class="is-total"><td></td><td>Opening balance</td><td></td><td></td><td></td><td class="num">{{ number_format($opening) }}</td></tr>
            @foreach($transactions as $transaction)
                <tr>
                    <td>{{ $transaction->created_at?->format('d M Y') }}</td>
                    <td class="wrap">{{ $transaction->name() }}@if($transaction->description), {{ $transaction->description }}@endif</td>
                    <td>{{ $transaction->reference }}</td>
                    <td class="num">{{ $transaction->isCredit() ? number_format($transaction->amount) : '' }}</td>
                    <td class="num">{{ $transaction->isCredit() ? '' : number_format($transaction->amount) }}</td>
                    <td class="num">{{ number_format($transaction->balance_after) }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot><tr class="is-grand"><td></td><td>Closing balance</td><td></td>
            <td class="num">{{ number_format($transactions->filter->isCredit()->sum('amount')) }}</td>
            <td class="num">{{ number_format($transactions->reject->isCredit()->sum('amount')) }}</td>
            <td class="num">{{ number_format($transactions->last()?->balance_after ?? $opening) }}</td></tr></tfoot>
    </table>
</x-statement>
@endsection
