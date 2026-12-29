@extends('layouts.app')
@section('title', 'Board - FedhaDesk')
@section('content')
@php
    use App\Support\Money;
    $may = auth()->user()->can('crm.manage'); $all = $stages->pluck('stage'); $tones = \App\Models\LeadStage::TONES;
    $amount = $stages->sum('amount'); $most = 6;
@endphp
<x-page-head title="Board" subtitle="Drag a lead to its next stage, up to the payout"><x-slot:actions>
    @if($may)<form method="GET" class="w-44"><x-form.select name="officer" aria-label="Whose leads" onchange="this.form.submit()"><option value="">Everybody</option>@foreach($officers as $one)<option value="{{ $one->id }}" @selected($officer === $one->id)>{{ $one->name }}</option>@endforeach</x-form.select></form><button type="button" class="kade-btn kade-btn-outline" onclick="openModal('stages')"><i class="ph ph-sliders-horizontal"></i> Stages</button>@endif
    @can('clients.manage')<a href="{{ route('leads.index', ['new' => 1]) }}" class="kade-btn kade-btn-primary"><i class="ph ph-plus"></i> Lead</a>@endcan
</x-slot:actions></x-page-head>

<section class="card p-5 mb-4">
    <div class="flex flex-wrap items-end justify-between gap-x-8 gap-y-2"><div><p class="text-sm text-gray-500">Open leads ask for</p><p class="text-2xl font-medium tracking-tight" id="board-amount">{{ Money::short($amount) }}</p></div><p class="text-sm text-gray-600">About <strong id="board-expected">{{ Money::short($stages->sum('expected')) }}</strong> is likely to become loans</p></div>
    <div class="flex h-3 rounded-full overflow-hidden bg-[#EDF0F9] mt-4" role="img" aria-label="Money by stage">@foreach($stages as $place => $row)<span data-part="{{ $row['stage']->id }}" class="crm-part" style="width:{{ $amount > 0 ? $row['amount'] / $amount * 100 : 0 }}%;background:{{ $tones[$place % 4][0] }}" title="{{ $row['stage']->name }}"></span>@endforeach</div>
</section>

<div class="crm-board" x-data="leadBoard()" x-ref="board">
    @foreach($stages as $place => $row)
        @php [$strong, $soft, $icon, $ink] = $tones[$place % 4]; $stage = $row['stage']; @endphp
        <section class="crm-stage" style="--soft:{{ $soft }};--strong:{{ $strong }};--ink-2:{{ $ink }}" data-stage="{{ $stage->id }}" data-amount="{{ $row['amount'] }}" data-count="{{ $row['leads']->count() }}" data-chance="{{ $stage->chance }}" @dragover.prevent="enter($el)" @dragleave="$el.contains($event.relatedTarget) || $el.classList.remove('is-over')" @drop.prevent="drop($el)">
            <header><div class="flex items-center justify-between"><span class="crm-stage-icon"><i class="ph-fill {{ $icon }}"></i></span><span class="crm-count">{{ $row['leads']->count() }}</span></div><h2 class="font-semibold leading-tight break-words mt-2.5">{{ $stage->name }}</h2><p class="text-xs text-gray-600 mt-0.5">{{ $stage->chance }}% likely</p></header>
            <p class="crm-sum font-semibold tabular-nums">{{ Money::short($row['amount']) }}</p>
            <div class="crm-cards">@foreach($row['leads']->take($most) as $lead)
                <article draggable="true" data-lead="{{ $lead->id }}" data-amount="{{ (float) $lead->amount }}" @dragstart="lift($el, $event)" @dragend="rest()" class="crm-card cursor-grab">
                    <a href="{{ route('leads.show', $lead) }}" draggable="false" class="font-medium leading-snug break-words hover:underline">{{ $lead->full_name }}</a>
                    <p class="font-semibold tabular-nums mt-1">{{ $lead->amount ? 'TZS '.number_format($lead->amount) : 'Amount not known' }}</p>
                    @if($lead->product)<p class="text-gray-600 text-xs">{{ $lead->product->name }}</p>@endif
                    @if($lead->follow_up_on)<p class="text-xs mt-2 {{ $lead->follow_up_on->lte(today()) ? 'text-red-700 font-medium' : 'text-gray-600' }}"><i class="ph ph-phone"></i> {{ $lead->follow_up_on->isToday() ? 'Today' : $lead->follow_up_on->format('d M') }}</p>@endif
                    <div class="mt-2 lg:hidden"><x-form.select aria-label="Stage of {{ $lead->full_name }}" @change="choose($el)">@foreach($all as $other)<option value="{{ $other->id }}" @selected($other->id === $stage->id)>{{ $other->name }}</option>@endforeach</x-form.select></div>
                </article>
            @endforeach</div>
            <p class="crm-none max-lg:hidden" @if($row['leads']->isNotEmpty()) hidden @endif>Drop a lead here</p>
            @if($row['leads']->count() > $most)<a href="{{ route('leads.index', ['stage' => $stage->id]) }}" class="text-sm font-medium text-center hover:underline">{{ $row['leads']->count() - $most }} more</a>@endif
        </section>
    @endforeach
    @foreach([['Applied', 'ph-tray', $applied, 'Waits for a decision', route('loans.applications')], ['Approved', 'ph-check-circle', $approved, 'Not paid out yet', route('loans.index', ['status' => 'Approved'])]] as [$name, $icon, $loans, $note, $url])
        <section class="crm-stage" style="--soft:#E9F1F0;--strong:#2F5D5B;--ink-2:#2F5D5B">
            <header><div class="flex items-center justify-between"><span class="crm-stage-icon"><i class="ph-fill {{ $icon }}"></i></span><span class="crm-count">{{ $loans->count() }}</span></div><h2 class="font-semibold leading-tight mt-2.5">{{ $name }}</h2><p class="text-xs text-gray-600 mt-0.5">{{ $note }}</p></header>
            <p class="font-semibold tabular-nums">{{ Money::short($loans->sum('approved_amount')) }}</p>
            @forelse($loans->take($most) as $loan)<a href="{{ route('loans.show', $loan) }}" class="crm-card hover:shadow-md"><span class="font-medium leading-snug break-words block">{{ $loan->client?->full_name }}</span><span class="font-semibold tabular-nums block mt-1">TZS {{ number_format($loan->approved_amount) }}</span><span class="text-gray-600 text-xs">{{ $loan->loan_no }}</span></a>
            @empty<p class="crm-none max-lg:hidden">Nobody here</p>@endforelse
            @if($loans->count() > $most)<a href="{{ $url }}" class="text-sm font-medium text-center hover:underline">{{ $loans->count() - $most }} more</a>@endif
        </section>
    @endforeach
</div>
@if($may)<x-modal id="stages" icon="ph-kanban" title="Stages" subtitle="In order. The first one is for new leads."><form method="POST" action="{{ route('crm.stages') }}" class="space-y-3" x-data="{ rows: @js($all->map(fn ($stage) => ['key' => 's'.$stage->id, 'id' => $stage->id, 'name' => $stage->name, 'chance' => $stage->chance])) }">@csrf
    <template x-for="(row, place) in rows" :key="row.key"><div class="flex items-end gap-2"><input type="hidden" :name="`stages[${place}][id]`" :value="row.id" :disabled="! row.id"><div class="flex-1 min-w-0"><label class="form-label" :for="`stage_${place}`">Name</label><input class="kade-input" :id="`stage_${place}`" :name="`stages[${place}][name]`" x-model="row.name" maxlength="60" required></div><div class="w-24"><label class="form-label" :for="`chance_${place}`">Likely (%)</label><input type="number" class="kade-input" :id="`chance_${place}`" :name="`stages[${place}][chance]`" x-model="row.chance" min="0" max="100" required></div><button type="button" class="kade-icon-btn mb-1" aria-label="Remove" x-show="rows.length > 2" @click="rows.splice(place, 1)"><i class="ph ph-trash"></i></button></div></template>
    <button type="button" class="kade-btn kade-btn-outline kade-btn-sm" x-show="rows.length < 10" @click="rows.push({ key: 'n' + Date.now(), id: null, name: '', chance: 50 })"><i class="ph ph-plus"></i> Stage</button>@include('insurer._buttons', ['modal' => 'stages', 'label' => 'Save'])</form></x-modal>@endif
@endsection
@push('scripts')
<script>
    // A card moves at once and the figures follow. The server is told meanwhile, and the card goes back if it says no.
    function leadBoard() {
        const url = @js(route('crm.move', 'LEAD'));
        const calm = matchMedia('(prefers-reduced-motion: reduce)').matches;
        const short = amount => 'TZS ' + (amount >= 1e9 ? (amount / 1e9).toFixed(2) + 'B' : amount >= 1e6 ? (amount / 1e6).toFixed(2) + 'M' : amount >= 1e3 ? (amount / 1e3).toFixed(1) + 'K' : Math.round(amount).toLocaleString('en'));

        return {
            card: null,

            lift(card, event) { this.card = card; event.dataTransfer.effectAllowed = 'move'; requestAnimationFrame(() => card.classList.add('is-lifted')); },
            rest() { this.card?.classList.remove('is-lifted'); this.card = null; this.$refs.board.querySelectorAll('.is-over').forEach(stage => stage.classList.remove('is-over')); },
            enter(stage) { if (this.card && this.card.closest('.crm-stage') !== stage) { stage.classList.add('is-over'); } },
            drop(stage) { const card = this.card; this.rest(); if (card) { this.move(card, stage); } },
            choose(select) { this.move(select.closest('.crm-card'), this.$refs.board.querySelector(`[data-stage="${select.value}"]`)); },

            async move(card, stage) {
                const from = card.closest('.crm-stage'), next = card.nextElementSibling;
                if (from === stage) { return; }
                this.place(card, from, stage, stage.querySelector('.crm-cards').firstElementChild);
                try {
                    const answer = await fetch(url.replace('LEAD', card.dataset.lead), { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' }, body: JSON.stringify({ stage: stage.dataset.stage }) });
                    if (! answer.ok) { throw new Error((await answer.json().catch(() => ({}))).message ?? 'It could not be moved.'); }
                } catch (problem) {
                    this.place(card, stage, from, next);
                    showToast(problem instanceof TypeError ? 'There is no connection. The lead went back.' : problem.message, 'error');
                }
            },

            place(card, from, to, before) {
                // Where every card stands now, so that each one glides to its new place.
                const cards = [...this.$refs.board.querySelectorAll('.crm-card')], were = new Map(cards.map(one => [one, one.getBoundingClientRect()]));
                to.querySelector('.crm-cards').insertBefore(card, before);
                const select = card.querySelector('select');
                if (select) { select.value = to.dataset.stage; }
                const amount = Number(card.dataset.amount);
                for (const [stage, sign] of [[from, -1], [to, 1]]) {
                    stage.dataset.count = Number(stage.dataset.count) + sign;
                    stage.dataset.amount = Math.max(0, Number(stage.dataset.amount) + sign * amount);
                    stage.querySelector('.crm-count').textContent = stage.dataset.count;
                    stage.querySelector('.crm-sum').textContent = short(Number(stage.dataset.amount));
                    stage.querySelector('.crm-none').hidden = Number(stage.dataset.count) > 0;
                }
                const stages = [...this.$refs.board.querySelectorAll('[data-stage]')], total = stages.reduce((sum, stage) => sum + Number(stage.dataset.amount), 0);
                stages.forEach(stage => { document.querySelector(`[data-part="${stage.dataset.stage}"]`).style.width = (total ? stage.dataset.amount / total * 100 : 0) + '%'; });
                document.getElementById('board-expected').textContent = short(Math.round(stages.reduce((sum, stage) => sum + stage.dataset.amount * stage.dataset.chance / 100, 0)));
                if (calm) { return; }
                cards.forEach(one => {
                    const was = were.get(one), now = one.getBoundingClientRect(), x = was.left - now.left, y = was.top - now.top;
                    if (x || y) { one.animate([{ transform: `translate(${x}px, ${y}px)` }, { transform: 'none' }], { duration: 240, easing: 'cubic-bezier(.2, .8, .2, 1)' }); }
                });
            },
        };
    }
</script>
@endpush
