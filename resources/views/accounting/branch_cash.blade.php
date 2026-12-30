@extends('layouts.app')
@section('title', 'Cash between branches - FedhaDesk')
@section('content')
@php use App\Models\BranchTransfer; use App\Support\Money; $user = auth()->user(); @endphp
@include('partials.module-tabs', ['module' => 'accounting'])
<x-page-head title="Cash between branches" subtitle="One branch sends, the other counts"><x-slot:actions><button type="button" class="kade-btn kade-btn-primary" onclick="openModal('sendCash')"><i class="ph ph-paper-plane-tilt"></i> Send cash</button></x-slot:actions></x-page-head>
@if(count($holdings))<div class="grid grid-cols-2 {{ min(8, count($holdings)) % 3 === 0 ? 'lg:grid-cols-3' : 'lg:grid-cols-4' }} gap-4 mb-4">@foreach($branches->filter(fn ($branch) => isset($holdings[$branch->id]))->take(8) as $branch)<x-stat-card icon="ph-buildings" :label="$branch->name" :value="Money::short($holdings[$branch->id])" hint2="Cash, bank and mobile" />@endforeach</div>@endif
<section class="card mb-4"><div class="card-header"><h2 class="font-semibold">On the way</h2></div><div class="overflow-x-auto"><table class="kade-table"><thead><tr><th>Number</th><th>From</th><th>To</th><th class="text-right">Amount (TZS)</th><th>Sent</th><th></th></tr></thead><tbody>
    @forelse($coming as $row)<tr><td class="font-medium">{{ $row->transfer_no }}</td><td>{{ $row->fromBranch->name }}</td><td>{{ $row->toBranch->name }}</td><td class="text-right tabular-nums font-semibold">{{ number_format($row->amount) }}</td><td>{{ $row->sent_on->format('d M Y') }}<span class="block text-xs text-gray-600">{{ $row->sender?->name }}{{ $row->note ? ', '.$row->note : '' }}</span></td>
        <td><div class="flex justify-end gap-2">
            @if($row->sent_by !== $user->id && (! $own || $own === $row->to_branch_id))<form method="POST" action="{{ route('accounting.branch_cash.receive', $row) }}" class="flex gap-2" data-confirm="Did you count TZS {{ number_format($row->amount) }}?">@csrf<select name="payment_method" class="kade-input !w-auto !py-1" aria-label="Where it goes">@foreach(BranchTransfer::PLACES as $value => $label)<option value="{{ $value }}">Into {{ strtolower($label) }}</option>@endforeach</select><button class="kade-btn kade-btn-primary kade-btn-xs">Counted</button></form>@endif
            @if($row->sent_by === $user->id || $user->can('till.review'))<form method="POST" action="{{ route('accounting.branch_cash.back', $row) }}" data-confirm="Is the money back at {{ $row->fromBranch->name }}?">@csrf<button class="kade-btn kade-btn-outline kade-btn-xs">Take back</button></form>@endif
        </div></td></tr>
    @empty<tr><td colspan="6"><x-empty icon="ph-truck" title="Nothing is on the way" /></td></tr>@endforelse
</tbody></table></div></section>
<section class="card"><div class="card-header"><h2 class="font-semibold">Done</h2></div><x-list-tools :rows="$transfers" /><div class="overflow-x-auto"><table class="kade-table"><thead><tr><th>Number</th><th>From</th><th>To</th><th class="text-right">Amount (TZS)</th><th>Sent</th><th>Counted</th></tr></thead><tbody>
    @forelse($transfers as $row)<tr><td class="font-medium">{{ $row->transfer_no }}</td><td>{{ $row->fromBranch->name }}</td><td>{{ $row->toBranch->name }}</td><td class="text-right tabular-nums">{{ number_format($row->amount) }}</td><td>{{ $row->sent_on->format('d M Y') }}, {{ $row->sender?->name }}</td><td>@if($row->received_on){{ $row->received_on->format('d M Y') }}, {{ $row->receiver?->name }}@else<span class="badge badge-gray">Taken back</span>@endif</td></tr>
    @empty<tr><td colspan="6"><x-empty icon="ph-check-circle" title="Nothing yet" /></td></tr>@endforelse
</tbody></table></div>@if($transfers->hasPages())<div class="p-4">{{ $transfers->links() }}</div>@endif</section>
<x-modal id="sendCash" icon="ph-paper-plane-tilt" title="Send cash to another branch"><form method="POST" action="{{ route('accounting.branch_cash.store') }}" class="space-y-4">@csrf
    <div class="grid sm:grid-cols-2 gap-4">
        <x-field label="From" name="from_branch_id" required :error="$errors->first('from_branch_id')"><x-form.select id="from_branch_id" name="from_branch_id" required>@foreach($own ? $branches->where('id', $own) : $branches as $branch)<option value="{{ $branch->id }}" @selected(old('from_branch_id') == $branch->id)>{{ $branch->name }}</option>@endforeach</x-form.select></x-field>
        <x-field label="To" name="to_branch_id" required :error="$errors->first('to_branch_id')"><x-form.select id="to_branch_id" name="to_branch_id" required><option value="">Choose</option>@foreach($branches as $branch)@continue($branch->id === $own)<option value="{{ $branch->id }}" @selected(old('to_branch_id') == $branch->id)>{{ $branch->name }}</option>@endforeach</x-form.select></x-field>
        <x-field label="Amount (TZS)" name="amount" required :error="$errors->first('amount')"><x-form.input type="number" id="amount" name="amount" min="1" step="any" value="{{ old('amount') }}" required /></x-field>
        <x-field label="Taken from" name="payment_method" required><x-form.select id="payment_method" name="payment_method">@foreach(BranchTransfer::PLACES as $value => $label)<option value="{{ $value }}" @selected(old('payment_method') === $value)>{{ $label }}</option>@endforeach</x-form.select></x-field>
        <x-field label="Date" name="sent_on" required :error="$errors->first('sent_on')"><x-form.input type="date" id="sent_on" name="sent_on" max="{{ today()->toDateString() }}" value="{{ old('sent_on', today()->toDateString()) }}" required /></x-field>
        <x-field label="Note" name="note"><x-form.input id="note" name="note" maxlength="255" value="{{ old('note') }}" placeholder="Who carries it" /></x-field>
    </div>@include('insurer._buttons', ['modal' => 'sendCash', 'label' => 'Send'])</form></x-modal>
@if($errors->hasAny(['from_branch_id', 'to_branch_id', 'amount', 'sent_on']))<script>document.addEventListener('DOMContentLoaded', () => openModal('sendCash'))</script>@endif
@endsection
