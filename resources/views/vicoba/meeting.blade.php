@extends('layouts.app')

@section('title', 'Meeting Ledger - ' . $group->name)

@section('content')
@include('partials.module-tabs', ['module' => 'vicoba', 'vicobaGroup' => $group])
@php
    $cf = $group->config;
    $marks = \App\Models\VicobaAttendance::STATUSES;
    $agendaThen = $online ? mb_substr(str_replace(["\r", "\n"], ['', ', '], (string) $online->agenda), 0, 2000) : null;
    $rows = $group->members->mapWithKeys(function ($client) use ($online, $cameOnline, $requests, $openFines, $openLoans) {
        $id = $client->pivot->id;
        $was = fn (string $key, mixed $usual = '') => old("items.{$id}.{$key}", $usual);

        return [$id => ['attendance' => $was('attendance', ! $online || in_array($client->id, $cameOnline, true) ? 'Present' : 'Absent'), 'shares' => $was('shares'), 'social_fund' => $was('social_fund'), 'fine' => $was('fine'), 'loan_repayment' => $was('loan_repayment'), 'loan_disbursed' => $was('loan_disbursed', $requests->has($id) ? (float) $requests[$id]->amount : '')]];
    });
@endphp
<x-page-head title="Record a meeting" :subtitle="$group->name.', a share is TZS '.number_format($cf['share_value'])" :backUrl="route('vicoba.show', $group)"><x-slot:actions>@if($group->members->isNotEmpty() && $group->cycle_status === 'Active')<button type="button" class="kade-btn kade-btn-outline" onclick="openModal('away')"><i class="ph ph-wifi-slash"></i> Take it offline</button>@endif</x-slot:actions></x-page-head>
@if($group->members->isEmpty())
    <section class="card"><x-empty icon="ph-users-three" title="Add the members first"><x-slot:action><a href="{{ route('vicoba.members.add', $group) }}" class="kade-btn kade-btn-primary">Add members</a></x-slot:action></x-empty></section>
@else
<form method="POST" action="{{ route('vicoba.meeting.store', $group->id) }}" id="meetingForm" class="space-y-4"
    x-data="{ rows: @js($rows), value: {{ (float) $cf['share_value'] }}, box: {{ $group->box_money }}, fund: {{ (float) $group->loan_fund }}, finesToFund: @js($cf['fines_to'] === 'loan_fund'), counted: @js(old('cash_counted', '')),
        sum(key) { return Object.values(this.rows).reduce((total, row) => total + (Number(row[key]) || 0), 0); },
        get cashIn() { return this.sum('shares') * this.value + this.sum('social_fund') + this.sum('fine') + this.sum('loan_repayment'); },
        get after() { return this.box + this.cashIn - this.sum('loan_disbursed'); },
        get canLend() { return this.fund + this.sum('shares') * this.value + this.sum('loan_repayment') + (this.finesToFund ? this.sum('fine') : 0) - this.sum('loan_disbursed'); },
        here(row) { return row.attendance === 'Present' || row.attendance === 'Late'; },
        fill(key, amount) { Object.values(this.rows).forEach(row => { if (this.here(row) && ! row[key]) { row[key] = amount; } }); },
        money(amount) { return amount.toLocaleString('en-US'); } }">
    @csrf
    <section class="card p-5"><div class="grid sm:grid-cols-3 gap-4">
        <x-field label="Date" name="meeting_date" required :error="$errors->first('meeting_date')"><x-form.input type="date" name="meeting_date" value="{{ old('meeting_date', ($online?->starts_at ?? today())->toDateString()) }}" max="{{ today()->toDateString() }}" required /></x-field>
        <x-field label="Place" name="place"><x-form.input name="place" :value="old('place', $online ? 'Online' : $cf['meeting_place'])" maxlength="255" /></x-field>
        <x-field label="Agenda" name="agenda"><x-form.input name="agenda" :value="old('agenda', $agendaThen)" maxlength="2000" /></x-field>
    </div></section>

    <section class="card">
        <div class="card-header flex-wrap gap-2"><h2 class="font-semibold">Members</h2><div class="flex flex-wrap gap-2">
            <button type="button" class="kade-btn kade-btn-outline kade-btn-sm" @click="fill('shares', {{ max(1, (int) $cf['min_shares']) }})">{{ max(1, (int) $cf['min_shares']) }} {{ (int) $cf['min_shares'] > 1 ? 'shares' : 'share' }} each</button>
            @if($cf['social_fund_amount'] > 0)<button type="button" class="kade-btn kade-btn-outline kade-btn-sm" @click="fill('social_fund', {{ (float) $cf['social_fund_amount'] }})">Social fund of {{ number_format($cf['social_fund_amount']) }} each</button>@endif
        </div></div>
        @error('items')<p class="notice notice-danger mx-5 mt-4">{{ $message }}</p>@enderror
        <div class="overflow-x-auto"><table class="kade-table">
            <thead><tr><th>Member</th><th>Attendance</th><th>Shares{{ $cf['max_shares'] > 0 ? ' (up to '.$cf['max_shares'].')' : '' }}</th><th>Social fund</th><th>Fine paid</th><th>Loan repaid</th><th>New loan</th></tr></thead>
            <tbody>
                @foreach($group->members as $client)
                    @php $m = $client->pivot; $loans = $openLoans->get($m->id, collect()); $owed = (float) $loans->sum('balance'); $due = $loans->sum(fn ($loan) => min((float) $loan->balance, $loan->arrears + (float) $loan->weekly_installment)); $fine = (float) $openFines->get($m->id, 0); $request = $requests->get($m->id); $limit = max(0, (float) $m->share_capital * (float) $cf['max_loan_multiple'] - $owed); @endphp
                    <tr>
                        <td class="min-w-56"><x-person :of="$client" :sub="'Shares '.number_format($m->share_capital).($cf['max_loan_multiple'] > 0 ? ', can borrow '.number_format($limit) : '')" />
                            @if($owed > 0)<span class="block text-xs text-amber-800">Owes {{ number_format($owed) }}, brings {{ number_format($due) }} today</span>@endif
                            @if($fine > 0)<span class="block text-xs text-red-700">Fine not paid: {{ number_format($fine) }}</span>@endif
                            @if($request)<span class="block text-xs text-green-800">Loan of {{ number_format($request->amount) }} agreed, {{ $request->weeks }} weeks</span>@endif</td>
                        <td class="min-w-36"><select class="kade-input" name="items[{{ $m->id }}][attendance]" x-model="rows[{{ $m->id }}].attendance" aria-label="Attendance of {{ $client->full_name }}">@foreach($marks as $mark)<option>{{ $mark }}</option>@endforeach</select></td>
                        @foreach(['shares' => 'Shares', 'social_fund' => 'Social fund', 'fine' => 'Fine', 'loan_repayment' => 'Loan repaid', 'loan_disbursed' => 'New loan'] as $key => $label)
                            <td class="{{ $key === 'shares' ? 'min-w-24' : 'min-w-32' }}"><input class="kade-input text-right tabular-nums" type="number" min="0" step="{{ $key === 'shares' ? 1 : '0.01' }}" name="items[{{ $m->id }}][{{ $key }}]" x-model="rows[{{ $m->id }}].{{ $key }}" placeholder="0" aria-label="{{ $label }} of {{ $client->full_name }}">
                                @if($key === 'shares')<span class="block text-xs text-gray-500 text-right mt-1" x-show="rows[{{ $m->id }}].shares" x-text="money(rows[{{ $m->id }}].shares * value)"></span>@endif</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
            <tfoot><tr class="font-semibold"><td colspan="2">Total</td><td class="text-right tabular-nums" x-text="money(sum('shares') * value)"></td>@foreach(['social_fund', 'fine', 'loan_repayment', 'loan_disbursed'] as $key)<td class="text-right tabular-nums" x-text="money(sum('{{ $key }}'))"></td>@endforeach</tr></tfoot>
        </table></div>
        @if($cf['fine_amount'] > 0 || $cf['late_fine'] > 0)<label class="flex items-center gap-2 px-5 py-4 text-sm border-t border-gray-100"><input type="hidden" name="auto_fine_absent" value="0"><input type="checkbox" name="auto_fine_absent" value="1" @checked(old('auto_fine_absent', $online ? '0' : '1') === '1')> Give a fine to those who are absent (TZS {{ number_format($cf['fine_amount']) }}) or late (TZS {{ number_format($cf['late_fine']) }}). They owe it until it is paid.</label>@endif
    </section>

    <section class="card p-5"><div class="grid grid-cols-1 lg:grid-cols-[minmax(0,1fr)_22rem] gap-6">
        <x-field label="Minutes: what was said and decided" name="minutes"><x-form.textarea name="minutes" rows="6" maxlength="20000">{{ old('minutes', $online ? mb_substr((string) $online->minutes, 0, 20000) : null) }}</x-form.textarea></x-field>
        <div class="space-y-3 text-sm">
            @foreach(['Came in' => 'cashIn', 'Lent out' => "sum('loan_disbursed')", 'Left to lend' => 'canLend', 'Should be in the box now' => 'after'] as $label => $what)<div class="flex justify-between"><span class="text-gray-600">{{ $label }}</span><b class="tabular-nums" :class="{{ $what }} < 0 && 'text-red-700'" x-text="money({{ $what }})"></b></div>@endforeach
            <x-field label="Cash counted in the box" name="cash_counted" :error="$errors->first('cash_counted')"><input class="kade-input" type="number" min="0" step="0.01" name="cash_counted" x-model="counted"></x-field>
            <p x-show="counted !== ''" :class="Number(counted) === after ? 'text-green-700' : 'text-red-700'" x-text="Number(counted) === after ? 'It agrees.' : (Number(counted) > after ? 'Over by ' : 'Short by ') + money(Math.abs(Number(counted) - after))"></p>
        </div></div>
        <div class="flex justify-end mt-5"><button type="submit" class="kade-btn kade-btn-primary"><i class="ph ph-floppy-disk"></i> Save meeting</button></div></section>
</form>
<x-modal id="away" icon="ph-wifi-slash" title="Record it without internet" :subtitle="$group->name"><div x-data="takeAway(@js(route('vicoba.away.take', $group)), {{ $group->id }})">
    <div x-show="isReady" x-cloak><p class="text-sm">The group is on this device for 7 days. Where there is no internet, open FedhaDesk on this device and choose “Record a group meeting without internet”.</p>
        <div class="flex justify-end gap-2 mt-5"><button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('away')">Close</button><a href="{{ route('vicoba.away') }}" class="kade-btn kade-btn-primary">Open it now</a></div></div>
    <div x-show="! isReady && isWritten" x-cloak><p class="text-sm">A meeting of this group is already written on this device and was not sent. Send it first, because it changes what everybody owes.</p>
        <div class="flex justify-end mt-5"><a href="{{ route('vicoba.away') }}" class="kade-btn kade-btn-primary">Open it</a></div></div>
    <form x-show="! isReady && ! isWritten" class="space-y-4" @submit.prevent="go()">
        <p class="text-sm">The names, shares and debts of the members are kept on this device, locked with a PIN you choose. Do it while there is internet, on the device you take along.</p>
        <div class="grid sm:grid-cols-2 gap-4"><x-field label="PIN" name="away_pin" required hint="At least 6. Letters make it stronger."><input type="password" id="away_pin" class="kade-input" x-model="pin" autocomplete="new-password" required></x-field>
            <x-field label="The same again" name="away_again" required><input type="password" id="away_again" class="kade-input" x-model="again" autocomplete="new-password" required></x-field></div>
        <p class="text-sm text-gray-600">Nobody can open it without the PIN, not even FedhaDesk. If it is forgotten, what was written is lost.</p>
        <p class="form-error" role="alert" x-show="problem" x-text="problem"></p>
        <div class="flex justify-end gap-2"><button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('away')">Cancel</button><button type="submit" class="kade-btn kade-btn-primary" :disabled="isBusy" x-text="isBusy ? 'Keeping it…' : 'Keep on this device'"></button></div>
    </form>
</div></x-modal>
@endif
@endsection
