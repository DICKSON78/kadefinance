@extends('layouts.app')

@section('title', 'Mobile Payments')

@section('content')
<div class="space-y-6">
    <x-page-head icon="ph-device-mobile" icon-tone="gold" title="Mobile Payments" subtitle="Clickpesa USSD-PUSH collections across all institutions">
        <x-slot:actions>
            <form method="GET" action="{{ route('saas.payments') }}" class="flex items-center gap-2">
                <x-form.select name="institution_id" style="width:200px;">
                    <option value="">All institutions</option>
                    @foreach($institutions as $institution)
                        <option value="{{ $institution->id }}" {{ request('institution_id') == $institution->id ? 'selected' : '' }}>{{ $institution->name }}</option>
                    @endforeach
                </x-form.select>
                <x-form.select name="status">
                    <option value="">All statuses</option>
                    @foreach(['Pending', 'Processing', 'Success', 'Failed'] as $status)
                        <option value="{{ $status }}" {{ request('status') === $status ? 'selected' : '' }}>{{ $status }}</option>
                    @endforeach
                </x-form.select>
                <x-form.input type="text" name="q" value="{{ request('q') }}" placeholder="Reference / loan no..." style="width:200px;" />
                <button type="submit" class="kade-btn kade-btn-primary"><i class="ph ph-magnifying-glass"></i> Filter</button>
            </form>
        </x-slot:actions>
    </x-page-head>

    <x-stat-cards :cards="$cards" />

    <div class="card">
        <x-list-tools :rows="$transactions" />
        <div class="card-body p-0">
            <table class="kade-table">
                <thead>
                    <tr>
                        <th>Ref</th>
                        <th>Institution</th>
                        <th>For</th>
                        <th>Customer</th>
                        <th>Amount</th>
                        <th>Channel</th>
                        <th>Status</th>
                        <th>Paid</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($transactions as $transaction)
                        <tr>
                            <td class="font-mono text-xs">{{ $transaction->order_reference }}</td>
                            <td class="font-medium">{{ $transaction->institution_name }}</td>
                            <td>{{ $transaction->loan_no ?? $transaction->invoice_no ?? '-' }}</td>
                            <td>{{ $transaction->phone }}</td>
                            <td>TZS {{ number_format($transaction->amount) }}</td>
                            <td>{{ $transaction->channel ?? '-' }}</td>
                            <td>
                                <span class="badge {{ match($transaction->status) {
                                    'Success' => 'bg-green-100 text-green-800',
                                    'Failed' => 'bg-red-100 text-red-800',
                                    default => 'bg-blue-100 text-blue-800',
                                } }}">{{ $transaction->status }}</span>
                                @if($transaction->message)<span class="block text-xs text-gray-500">{{ $transaction->message }}</span>@endif
                            </td>
                            <td>{{ optional($transaction->paid_at)->format('d M Y H:i') }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="text-center text-gray-500 py-8">No mobile payment transactions found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($transactions->hasPages())
            <div class="card-body border-t border-gray-200">
                {{ $transactions->links() }}
            </div>
        @endif
    </div>
</div>
@endsection