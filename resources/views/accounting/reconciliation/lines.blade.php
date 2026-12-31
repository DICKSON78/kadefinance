@extends('layouts.app')
@section('title', $coa->name.' statement - FedhaDesk')
@section('content')
@php
    use App\Support\Money;
    $facts = $books->map(fn ($book) => ['id' => $book->id, 'amount' => $book->moved(), 'day' => $book->journal->entry_date->format('d M Y'), 'no' => $book->journal->journal_no, 'what' => Str::limit($book->journal->description, 70)])->values();
@endphp
@include('partials.module-tabs', ['module' => 'accounting'])
<x-page-head title="{{ $coa->name }}" subtitle="Lines of the bank that nothing in the books explains" back="1" backUrl="{{ route('accounting.reconciliation.index') }}"><x-slot:actions><a href="{{ route('accounting.reconciliation.create', ['coa_id' => $coa->id]) }}" class="kade-btn kade-btn-primary"><i class="ph ph-check-square"></i> Reconcile</a></x-slot:actions></x-page-head>
<x-stat-cards :cards="[
    ['ph-list-numbers', 'Lines of the bank', number_format($counts['all']), number_format($counts['all'] - $counts['open']).' explained'],
    ['ph-question', 'Not explained', number_format($counts['open']), $counts['open'] ? 'Each one needs an answer' : 'Nothing is left'],
    ['ph-arrow-down-left', 'Came in, not in the books', Money::short($counts['in']), 'Somebody paid and was not credited'],
    ['ph-arrow-up-right', 'Went out, not in the books', Money::short($counts['out']), 'Charges, or money that must be asked about'],
]" />
<div x-data="{ line: null, amount: 0, chosen: [], books: @js($facts), find: '',
    get fit() { const text = this.find.toLowerCase(); return this.books.filter(book => (this.amount > 0) === (book.amount > 0) && (! text || (book.no + book.what + Math.abs(book.amount)).toLowerCase().includes(text))).sort((a, b) => Math.abs(Math.abs(a.amount) - Math.abs(this.amount)) - Math.abs(Math.abs(b.amount) - Math.abs(this.amount))).slice(0, 60); },
    get sum() { return Math.round(this.books.filter(book => this.chosen.includes(String(book.id))).reduce((sum, book) => sum + book.amount, 0) * 100) / 100; },
    money(amount) { return Math.abs(amount).toLocaleString('en-US', { minimumFractionDigits: 2 }); },
    open(box, action, amount, what) { this.amount = amount; this.line = what; this.chosen = []; this.find = ''; document.querySelector('#' + box + ' form').action = action; openModal(box); } }">
<section class="card mb-4"><div class="card-header"><h2 class="font-semibold">To explain</h2></div><div class="overflow-x-auto"><table class="kade-table">
    <thead><tr><th data-mark="ph-question">Date</th><th>What the bank wrote</th><th>Reference</th><th class="text-right">In</th><th class="text-right">Out</th><th></th></tr></thead><tbody>
    @forelse($lines as $line)<tr><td class="whitespace-nowrap">{{ $line->happened_on->format('d M Y') }}</td><td class="min-w-52">{{ $line->description ?? '—' }}</td><td class="whitespace-nowrap">{{ $line->reference ?? '—' }}</td><td class="text-right tabular-nums whitespace-nowrap font-semibold">{{ $line->amount > 0 ? number_format($line->amount, 2) : '' }}</td><td class="text-right tabular-nums whitespace-nowrap font-semibold">{{ $line->amount < 0 ? number_format(-$line->amount, 2) : '' }}</td>
        <td><div class="flex justify-end gap-2"><button type="button" class="kade-btn kade-btn-primary kade-btn-xs" @click="open('joinLine', @js(route('accounting.reconciliation.match', $line)), {{ $line->amount }}, @js($line->happened_on->format('d M Y').', '.($line->description ?? $line->reference)))">Find it</button><button type="button" class="kade-btn kade-btn-outline kade-btn-xs" @click="open('writeLine', @js(route('accounting.reconciliation.write', $line)), {{ $line->amount }}, @js($line->happened_on->format('d M Y').', '.($line->description ?? $line->reference)))">Write it in</button></div></td></tr>
    @empty<tr><td colspan="6"><x-empty icon="ph-seal-check" title="Every line of the bank is explained" subtitle="Bring in the next statement when you have it." /></td></tr>@endforelse
</tbody></table></div>@if($lines->hasPages())<div class="p-4">{{ $lines->links() }}</div>@endif</section>
<x-modal id="joinLine" size="xl" icon="ph-link" title="Which entries are this movement?" subtitle="Tick one, or several that the bank shows as one"><form method="POST" action="" class="space-y-4">@csrf
    <div class="rounded-xl bg-[#EDF0F9] p-4 flex flex-wrap justify-between gap-3 text-sm"><span x-text="line"></span><strong class="tabular-nums" x-text="(amount > 0 ? 'In ' : 'Out ') + money(amount)"></strong></div>
    <x-form.input icon="ph-magnifying-glass" type="search" x-model="find" placeholder="Number, words or amount" aria-label="Find an entry" />
    <div class="overflow-auto max-h-[45vh]"><table class="kade-table"><thead><tr><th></th><th>Date</th><th>Journal</th><th>What for</th><th class="text-right">Amount</th></tr></thead><tbody>
        <template x-for="book in fit" :key="book.id"><tr><td><input type="checkbox" name="books[]" :value="book.id" x-model="chosen" class="size-4 accent-[#5F6299]" :aria-label="book.no"></td><td class="whitespace-nowrap" x-text="book.day"></td><td class="whitespace-nowrap" x-text="book.no"></td><td x-text="book.what"></td><td class="text-right tabular-nums whitespace-nowrap" :class="Math.abs(book.amount - amount) < 0.01 && 'font-semibold text-green-700'" x-text="money(book.amount)"></td></tr></template>
        <tr x-show="fit.length === 0"><td colspan="5" class="text-center text-gray-600 py-6">Nothing in the books near this date. If a payment was never recorded, record it on its loan first, or write it in.</td></tr></tbody></table></div>
    <div class="flex flex-wrap items-center justify-between gap-3"><span class="text-sm">Chosen: <strong class="tabular-nums" :class="Math.abs(sum - amount) < 0.01 ? 'text-green-700' : 'text-red-700'" x-text="money(sum)"></strong></span><div class="flex gap-3"><button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('joinLine')">Cancel</button><button type="submit" class="kade-btn kade-btn-primary" :disabled="Math.abs(sum - amount) >= 0.01">Join</button></div></div></form></x-modal>
<x-modal id="writeLine" icon="ph-pencil-line" title="Write it in the books" subtitle="For what only the bank knew. A payment on a loan is recorded on the loan instead."><form method="POST" action="" class="space-y-4">@csrf
    <div class="rounded-xl bg-[#EDF0F9] p-4 flex flex-wrap justify-between gap-3 text-sm"><span x-text="line"></span><strong class="tabular-nums" x-text="(amount > 0 ? 'In ' : 'Out ') + money(amount)"></strong></div>
    <x-field label="What it was" name="w_coa" required hint="Money nobody can explain yet goes to Accounts Payable, until its owner is found"><x-form.select id="w_coa" name="coa_id" required><option value="">Choose the account</option>@foreach($others->groupBy('type') as $type => $group)<optgroup label="{{ $type }}">@foreach($group as $other)<option value="{{ $other->id }}">{{ $other->code }} {{ $other->name }}</option>@endforeach</optgroup>@endforeach</x-form.select></x-field>
    <x-field label="Words for the books" name="w_note" required><x-form.input id="w_note" name="note" maxlength="200" placeholder="e.g. Monthly charge of the bank" required /></x-field>
    @include('insurer._buttons', ['modal' => 'writeLine', 'label' => 'Write it in'])</form></x-modal>
</div>
@if($joined->isNotEmpty())<section class="card"><div class="card-header"><div><h2 class="font-semibold">Explained</h2><p class="text-sm text-gray-500">The last 30</p></div></div><div class="overflow-x-auto"><table class="kade-table">
    <thead><tr><th data-mark="ph-link">Date</th><th>What the bank wrote</th><th class="text-right">Amount</th><th>In the books</th><th></th></tr></thead><tbody>
    @foreach($joined as $line)<tr><td class="whitespace-nowrap">{{ $line->happened_on->format('d M Y') }}</td><td class="min-w-44">{{ $line->description ?? $line->reference }}</td><td class="text-right tabular-nums whitespace-nowrap">{{ number_format($line->amount, 2) }}</td><td>@foreach($line->matches as $match)<a class="block hover:underline" href="{{ route('accounting.journals.show', $match->bookLine->journal_id) }}">{{ $match->bookLine->journal->journal_no }}, {{ Str::limit($match->bookLine->journal->description, 50) }}</a>@endforeach</td><td class="text-right"><form method="POST" action="{{ route('accounting.reconciliation.unmatch', $line) }}">@csrf<button class="kade-btn kade-btn-outline kade-btn-xs" data-confirm="Take this pair apart? The books stay as they are.">Take apart</button></form></td></tr>@endforeach
</tbody></table></div></section>@endif
@endsection
