@extends('layouts.app')

@section('title', 'Portfolio Report - FedhaDesk')

@section('content')
@include('partials.module-tabs', ['module' => 'reports'])

<x-page-head icon="ph-briefcase" iconTone="brand" title="Portfolio Report" subtitle="Active loan book — value, product & officer breakdown">
    <x-slot:actions>
        <form method="GET" class="flex flex-wrap items-center gap-2">
            <x-form.input type="date" name="from" value="{{ $from->format('Y-m-d') }}" class="!w-auto" />
            <x-form.input type="date" name="to" value="{{ $to->format('Y-m-d') }}" class="!w-auto" />
            <button type="submit" class="kade-btn kade-btn-outline"><i class="ph ph-magnifying-glass"></i> Filter</button>
        </form>
        <button onclick="window.print()" class="kade-btn kade-btn-outline no-print"><i class="ph ph-printer"></i> Print</button>
    </x-slot:actions>
</x-page-head>

<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <x-stat-card icon="ph-invoice" tone="brand" label="Total Loans" value="{{ number_format($totalLoanCount) }}" hint2="All loans in this report" />
    <x-stat-card icon="ph-money-wavy" tone="blue" label="Total Principal" value="TZS {{ number_format($totalPrincipal, 0) }}" hint2="Paid out to borrowers" />
    <x-stat-card icon="ph-scales" tone="red" label="Principal still owed" value="TZS {{ number_format($totalOutstanding, 0) }}" hint2="{{ $totalPrincipal > 0 ? number_format($totalOutstanding / $totalPrincipal * 100, 1) . '% of principal' : 'Nothing lent' }}" />
    <x-stat-card icon="ph-check-circle" tone="green" label="Paid" value="TZS {{ number_format($totalPaid, 0) }}" hint2="Received from borrowers" />
</div>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
    <div class="card">
        <div class="card-header">
            <h2 class="text-lg font-semibold text-gray-900">Portfolio Mix</h2>
            <span class="text-xs text-gray-400">Principal owed by product</span>
        </div>
        <div class="card-body">
            <div class="relative" style="height:250px;">
                <canvas id="productChart"></canvas>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h2 class="text-lg font-semibold text-gray-900">Officer Portfolio</h2>
            <span class="text-xs text-gray-400">Principal owed by loan officer</span>
        </div>
        <div class="card-body">
            <div class="relative" style="height:250px;">
                <canvas id="officerChart"></canvas>
            </div>
        </div>
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
    <div class="card">
        <div class="card-header">
            <h2 class="text-lg font-semibold text-gray-900">By Product Type</h2>
        </div>
        <div class="card-body p-0">
            <table class="kade-table">
                <thead>
                    <tr>
                        <th>Product</th>
                        <th class="text-right">Count</th>
                        <th class="text-right">Principal</th>
                        <th class="text-right">Outstanding</th>
                        <th class="text-right">Paid</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($byProduct as $product)
                        <tr>
                            <td class="font-medium">{{ $product['name'] }}</td>
                            <td class="text-right">{{ number_format($product['count']) }}</td>
                            <td class="text-right">{{ number_format($product['principal'], 0) }}</td>
                            <td class="text-right text-red-600 font-medium">{{ number_format($product['outstanding'], 0) }}</td>
                            <td class="text-right text-green-600">{{ number_format($product['paid'], 0) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="text-center text-gray-500 py-8">No data.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h2 class="text-lg font-semibold text-gray-900">By Loan Officer</h2>
        </div>
        <div class="card-body p-0">
            <table class="kade-table">
                <thead>
                    <tr>
                        <th>Officer</th>
                        <th class="text-right">Count</th>
                        <th class="text-right">Principal</th>
                        <th class="text-right">Outstanding</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($byOfficer as $officer)
                        <tr>
                            <td><x-person :of="$officer['officer']" :empty="$officer['name']" /></td>
                            <td class="text-right">{{ number_format($officer['count']) }}</td>
                            <td class="text-right">{{ number_format($officer['principal'], 0) }}</td>
                            <td class="text-right text-red-600 font-medium">{{ number_format($officer['outstanding'], 0) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="text-center text-gray-500 py-8">No data.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h2 class="text-lg font-semibold text-gray-900">Recent Loans</h2>
        <a href="{{ route('loans.index') }}" class="text-xs text-[#4E5186] hover:underline">View all loans</a>
    </div>
    <div class="card-body p-0">
        <table class="kade-table">
            <thead>
                <tr>
                    <th>Loan Number</th>
                    <th>Client</th>
                    <th>Product</th>
                    <th class="text-right">Amount</th>
                    <th class="text-right">Outstanding</th>
                    <th>Status</th>
                    <th>Date</th>
                </tr>
            </thead>
            <tbody>
                @forelse($recentLoans as $loan)
                    <tr>
                        <td class="font-medium text-[#4E5186]">
                            <a href="{{ route('loans.show', $loan) }}" class="hover:underline">{{ $loan->loan_no }}</a>
                        </td>
                        <td><x-person :of="$loan->client" /></td>
                        <td>{{ $loan->product->name ?? '-' }}</td>
                        <td class="text-right">{{ number_format($loan->disbursed_amount, 0) }}</td>
                        <td class="text-right {{ (float) $loan->outstandingBalance > 0 ? 'text-red-600 font-medium' : 'text-gray-400' }}">{{ number_format($loan->outstandingBalance, 0) }}</td>
                        <td>
                            @if($loan->status === 'active' || $loan->status === 'Active')
                                <span class="badge bg-blue-100 text-blue-800">Active</span>
                            @elseif($loan->status === 'paid' || $loan->status === 'Paid')
                                <span class="badge bg-green-100 text-green-800">Paid</span>
                            @elseif($loan->status === 'overdue' || $loan->status === 'Overdue')
                                <span class="badge bg-red-100 text-red-800">Overdue</span>
                            @else
                                <span class="badge bg-gray-100 text-gray-800">{{ $loan->status }}</span>
                            @endif
                        </td>
                        <td>{{ $loan->created_at->format('d/m/Y') }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="text-center text-gray-500 py-8">No recent loans.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js" integrity="sha384-9nhczxUqK87bcKHh20fSQcTGD4qq5GhayNYSYWqwBkINBhOfQLg/P5HG5lF1urn4" crossorigin="anonymous"></script>
<script>
    const productData = @json($byProduct);
    const officerData = @json($byOfficer->map(fn (array $row) => collect($row)->except('officer')));
    const tzs = v => 'TZS ' + Number(v || 0).toLocaleString();

    const palette = ['#8FC1E3', '#F69872', '#FCC077', '#6E72A8', '#16a34a', '#ef4444', '#8b5cf6', '#f97316', '#14b8a6'];

    if (productData.length) {
        new Chart(document.getElementById('productChart'), {
            type: 'doughnut',
            data: {
                labels: productData.map(p => p.name),
                datasets: [{
                    label: 'Outstanding',
                    data: productData.map(p => p.outstanding),
                    backgroundColor: palette.slice(0, productData.length),
                    borderWidth: 2,
                }]
            },
            options: {
                responsive: true,
                cutout: '62%',
                plugins: {
                    legend: { position: 'bottom', labels: { boxWidth: 12, padding: 14 } },
                    tooltip: { callbacks: { label: ctx => ' ' + ctx.label + ': ' + tzs(ctx.parsed) } }
                }
            }
        });
    }

    if (officerData.length) {
        new Chart(document.getElementById('officerChart'), {
            type: 'bar',
            data: {
                labels: officerData.map(o => o.name),
                datasets: [{
                    label: 'Outstanding',
                    data: officerData.map(o => o.outstanding),
                    backgroundColor: '#6E72A8',
                    borderColor: '#6E72A8',
                    borderWidth: 1,
                    borderRadius: 5,
                }]
            },
            options: {
                responsive: true,
                indexAxis: 'y',
                plugins: {
                    legend: { display: false },
                    tooltip: { callbacks: { label: ctx => ' ' + tzs(ctx.parsed.x) } }
                },
                scales: {
                    x: { beginAtZero: true, ticks: { callback: v => 'TZS ' + Number(v).toLocaleString() } }
                }
            }
        });
    }
</script>
@endpush
@endsection