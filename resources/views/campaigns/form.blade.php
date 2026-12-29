@extends('layouts.app')
@section('title', ($campaign->exists ? $campaign->name : 'New campaign').' - FedhaDesk')
@section('content')
@php $filters = old('filters', $campaign->filters ?? []); $audience = old('audience', $campaign->audience); $when = old('when', $campaign->event ? 'event' : 'time'); $channel = old('channel', $campaign->channel); @endphp
<x-page-head :title="$campaign->exists ? e($campaign->name) : 'New campaign'" subtitle="Nothing is sent until you start it" back="1" :backUrl="$campaign->exists ? route('campaigns.show', $campaign) : route('campaigns.index')" />
<form method="POST" action="{{ $campaign->exists ? route('campaigns.update', $campaign) : route('campaigns.store') }}" x-ref="form" class="space-y-4"
    x-data="{ when: @js($when), channel: @js($channel), audience: @js($audience), reach: null, turn: 0,
        async count() { if (this.when === 'event') return; const turn = ++this.turn; const data = new FormData(this.$refs.form); const query = new URLSearchParams(); for (const [key, value] of data) if ((key === 'audience' || key.startsWith('filters')) && value) query.append(key, value); const answer = await fetch(@js(route('campaigns.reach')) + '?' + query, { headers: { Accept: 'application/json' } }); if (turn === this.turn) this.reach = answer.ok ? (await answer.json()).clients : null } }" x-init="$nextTick(() => count())">@csrf @if($campaign->exists)@method('PUT')@endif
    <x-steps save="Save campaign" :drafts="! $campaign->exists" :filled="$campaign->exists">
    <section class="card p-5 space-y-4" data-step="Message" data-icon="ph-chat-text"><h2 class="font-semibold">Message</h2>
        <div class="grid sm:grid-cols-2 gap-4">
            <x-field label="Name" name="name" required hint="Only your staff see it"><x-form.input name="name" id="name" value="{{ old('name', $campaign->name) }}" maxlength="100" required /></x-field>
            <x-field label="Send by" name="channel" required><select id="channel" name="channel" class="kade-input" x-model="channel">@foreach(\App\Models\Campaign::CHANNELS as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select></x-field>
        </div>
        <div x-show="channel !== 'sms'"><x-field label="Subject of the email" name="subject" required><input id="subject" name="subject" value="{{ old('subject', $campaign->subject) }}" maxlength="150" class="kade-input" :required="channel !== 'sms'"></x-field></div>
        @include('partials.message-box', ['id' => 'message', 'value' => $campaign->message, 'max' => 1000])
    </section>
    <section class="card p-5 space-y-4" data-step="When" data-icon="ph-calendar-dots"><h2 class="font-semibold">When</h2>
        <div class="flex flex-wrap gap-5 text-sm"><label class="flex items-center gap-2"><input type="radio" name="when" value="time" x-model="when" @change="count()"> On a day</label><label class="flex items-center gap-2"><input type="radio" name="when" value="event" x-model="when"> Each time something happens</label></div>
        <div class="grid sm:grid-cols-2 gap-4" x-show="when === 'time'">
            <x-field label="Day and time" name="next_at" hint="Leave empty to send as soon as you start it"><x-form.input type="datetime-local" name="next_at" id="next_at" value="{{ old('next_at', $campaign->next_at?->format('Y-m-d\TH:i')) }}" /></x-field>
            <x-field label="Repeat" name="repeats"><select id="repeats" name="repeats" class="kade-input">@foreach(\App\Models\Campaign::REPEATS as $value => $label)<option value="{{ $value }}" @selected(old('repeats', $campaign->repeats) === $value)>{{ $label }}</option>@endforeach</select></x-field>
        </div>
        <div x-show="when === 'event'"><x-field label="When this happens" name="event"><select id="event" name="event" class="kade-input" :required="when === 'event'"><option value="">Choose</option>@foreach(\App\Models\Campaign::EVENTS as $value => $label)<option value="{{ $value }}" @selected(old('event', $campaign->event) === $value)>{{ $label }}</option>@endforeach</select></x-field></div>
    </section>
    <section class="card p-5 space-y-4" data-step="Who" data-icon="ph-users" @change="count()"><h2 class="font-semibold">Who</h2>
        <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4">
            <div x-show="when === 'time'"><label class="form-label" for="audience">Clients</label><select id="audience" name="audience" class="kade-input" x-model="audience">@foreach(\App\Models\Campaign::AUDIENCES as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select></div>
            <div x-show="when === 'time' && ['late', 'due', 'finished'].includes(audience)"><label class="form-label" for="days"><span x-text="{ late: 'At least this many days late', due: 'Due in the next days', finished: 'Paid off in the last days' }[audience]"></span></label><input type="number" id="days" name="filters[days]" min="1" max="3650" value="{{ $filters['days'] ?? '' }}" class="kade-input" :disabled="!['late', 'due', 'finished'].includes(audience)"></div>
            <div><label class="form-label" for="branch">Branch</label><select id="branch" name="filters[branch_id]" class="kade-input"><option value="">All branches</option>@foreach($branches as $branch)<option value="{{ $branch->id }}" @selected(($filters['branch_id'] ?? null) == $branch->id)>{{ $branch->name }}</option>@endforeach</select></div>
            <div x-show="when === 'event' || ['borrowers', 'late', 'due', 'approved', 'finished'].includes(audience)"><label class="form-label" for="product">Loan product</label><select id="product" name="filters[loan_product_id]" class="kade-input" :disabled="when === 'time' && !['borrowers', 'late', 'due', 'approved', 'finished'].includes(audience)"><option value="">All products</option>@foreach($products as $product)<option value="{{ $product->id }}" @selected(($filters['loan_product_id'] ?? null) == $product->id)>{{ $product->name }}</option>@endforeach</select></div>
            <div x-show="when === 'time'"><label class="form-label" for="group">Group</label><select id="group" name="filters[group_id]" class="kade-input" :disabled="when === 'event'"><option value="">All</option>@foreach($groups as $group)<option value="{{ $group->id }}" @selected(($filters['group_id'] ?? null) == $group->id)>{{ $group->name }}</option>@endforeach</select></div>
            <div><label class="form-label" for="gender">Gender</label><select id="gender" name="filters[gender]" class="kade-input"><option value="">Both</option>@foreach(['Female' => 'Women', 'Male' => 'Men'] as $value => $label)<option value="{{ $value }}" @selected(($filters['gender'] ?? null) === $value)>{{ $label }}</option>@endforeach</select></div>
        </div>
        <p class="text-sm" x-show="when === 'time' && reach !== null" x-cloak><strong x-text="reach === null ? '' : reach.toLocaleString()"></strong> clients today. Clients who do not want these messages are left out.</p>
    </section>
    </x-steps>
</form>
@endsection
