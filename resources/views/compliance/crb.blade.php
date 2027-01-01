@extends('layouts.app')
@section('title', 'Credit Bureau File - FedhaDesk')
@section('content')
@include('partials.module-tabs', ['module' => 'compliance'])
<x-page-head title="Credit Bureau File" subtitle="Loans that run, were never repaid, or were paid off since the last file"><x-slot:actions>
    <a href="{{ route('compliance.crb_export') }}" class="kade-btn kade-btn-outline"><i class="ph ph-download-simple"></i> Download</a>
    <button type="button" class="kade-btn kade-btn-primary" onclick="openModal('sentFile')" @disabled(! $total)><i class="ph ph-paper-plane-tilt"></i> Mark as sent</button>
</x-slot:actions></x-page-head>
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-table" label="Loans in the file" :value="number_format($total)" :hint2="'As of '.today()->format('d M Y')" />
    <x-stat-card icon="ph-user-minus" label="Did not agree" :value="number_format($excluded)" hint2="Borrowers left out" />
    <x-stat-card icon="ph-warning" label="Not complete" :value="number_format($incomplete)" hint2="The bureau may refuse them" />
    <x-stat-card icon="ph-paper-plane-tilt" label="Last sent" :value="$last ? $last->sent_on->format('d M Y') : 'Never'" :hint2="$last?->reference ?: ($last ? 'By '.$last->author?->name : 'No file yet')" />
</div>
@if($waits)<div class="notice notice-warning mb-4"><span><strong>No file was sent this month yet.</strong> Download it, send it to the bureau, then mark it as sent.</span></div>@endif
<div class="flex gap-2 mb-4 overflow-x-auto pb-1">@foreach(['all' => 'All', 'incomplete' => 'Not complete', 'closed' => 'Paid off', 'unpaid' => 'Never repaid'] as $value => $label)<a href="{{ route('compliance.crb', array_filter(['show' => $value === 'all' ? null : $value])) }}" class="kade-chip shrink-0 !px-4 !py-2 !text-sm {{ $show === $value ? 'active' : '' }}">{{ $label }}</a>@endforeach</div>
<section class="card mb-4"><x-list-tools :rows="$rows" /><div class="overflow-x-auto"><table class="kade-table"><thead><tr><th>Borrower</th><th>ID</th><th>Loan</th><th class="text-right">Lent</th><th class="text-right">Owed</th><th class="text-right">Late</th><th>Status</th></tr></thead><tbody>
    @forelse($rows as $row)<tr><td><x-person :of="$row['client']" :sub="$row['client']->client_no" /></td><td>{{ trim($row['client']->id_type.' '.$row['client']->id_number) ?: '—' }}@if($row['missing'])<span class="block text-xs text-[#A8660F]">Missing: {{ mb_strtolower(implode(', ', $row['missing'])) }}</span>@endif</td>
        <td><a href="{{ route('loans.show', $row['loan']) }}" class="font-medium hover:underline">{{ $row['loan']->loan_no }}</a></td><td class="text-right tabular-nums">{{ number_format((float) $row['loan']->disbursed_amount) }}</td><td class="text-right tabular-nums font-semibold">{{ number_format($row['owed']) }}</td>
        <td class="text-right tabular-nums">{{ $row['days'] ? $row['days'].' days' : '—' }}@if($row['late'])<span class="block text-xs text-gray-600">{{ number_format($row['late']) }}</span>@endif</td>
        <td><span class="badge badge-{{ ['Paid' => 'green', 'Written_Off' => 'red'][$row['loan']->status] ?? 'blue' }}">{{ ['Paid' => 'Paid off', 'Written_Off' => 'Never repaid'][$row['loan']->status] ?? 'Running' }}</span></td></tr>
    @empty<tr><td colspan="7"><x-empty icon="ph-identification-card" title="Nobody here" subtitle="Only borrowers who agreed to share their credit information are in the file." /></td></tr>@endforelse
</tbody></table></div>@if($rows->hasPages())<div class="p-4">{{ $rows->links() }}</div>@endif</section>
@if($sent->isNotEmpty())<section class="card p-5"><h2 class="font-semibold mb-3">Files that were sent</h2><ul class="grid sm:grid-cols-2 gap-2">@foreach($sent as $one)<li class="soft-row"><span>{{ $one->sent_on->format('d M Y') }}{{ $one->reference ? ', '.$one->reference : '' }}</span><b>{{ \Illuminate\Support\Str::after($one->about, ', ') }}</b></li>@endforeach</ul></section>@endif
<x-modal id="sentFile" icon="ph-paper-plane-tilt" title="The file was sent" :subtitle="$total.' loans'"><form method="POST" action="{{ route('compliance.crb_sent') }}" class="space-y-4">@csrf<div class="grid sm:grid-cols-2 gap-4">
    <x-field label="Day" name="sent_on" required><x-form.input type="date" id="sent_on" name="sent_on" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}" required /></x-field>
    <x-field label="Number the bureau gave" name="reference"><x-form.input id="reference" name="reference" maxlength="120" /></x-field></div>@include('insurer._buttons', ['modal' => 'sentFile', 'label' => 'Save'])</form></x-modal>
@endsection
