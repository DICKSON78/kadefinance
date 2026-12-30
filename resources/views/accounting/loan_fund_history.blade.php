@extends('layouts.app')

@section('title', 'Loan Fund Movements - FedhaDesk')

@section('content')
<x-page-head title="Loan fund movements" subtitle="Every amount put in or taken out" back="1" backUrl="{{ route('accounting.loan_fund') }}" />

<section class="card p-4 mb-4">
    <form method="GET" class="grid grid-cols-2 lg:flex items-end gap-3">
        <div class="lg:w-72"><label class="form-label" for="account_id">Account</label><x-form.select id="account_id" name="account_id"><option value="">All accounts</option>@foreach($accounts as $account)<option value="{{ $account->id }}" @selected(request('account_id') == $account->id)>{{ $account->name }}</option>@endforeach</x-form.select></div>
        <div class="lg:w-48"><label class="form-label" for="type">Direction</label><x-form.select id="type" name="type"><option value="">In and out</option><option value="Deposit" @selected(request('type') === 'Deposit')>In</option><option value="Withdrawal" @selected(request('type') === 'Withdrawal')>Out</option></x-form.select></div>
        <button type="submit" class="kade-btn kade-btn-primary"><i class="ph ph-funnel"></i> Show</button>
    </form>
</section>

<section class="card">
<x-list-tools :rows="$transactions" />
    @include('accounting._fund_table')
    @if($transactions->hasPages())<div class="px-5 py-4">{{ $transactions->links() }}</div>@endif
</section>
@endsection
