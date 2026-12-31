{{-- Where the borrower receives the loan. $by names the field of the way; $asked is what the application said. --}}
@php $asked = ['method' => $loan->payout_method, 'provider' => $loan->payout_provider, 'account' => $loan->payout_account, 'name' => $loan->payout_name]; $seller = $loan->givesGoods() ? $loan->vendor : null; $whose = $seller ? 'seller' : 'borrower'; $known = $seller ? ['phone' => $seller->phone, 'network' => null, 'bank' => null, 'number' => null, 'name' => $seller->payout_name ?? $seller->name] : ['phone' => $loan->client?->phone, 'network' => \App\Support\MoneyPlaces::networkOf($loan->client?->phone), 'bank' => \App\Support\MoneyPlaces::bankCalled($loan->client?->bank_name), 'number' => $loan->client?->bank_account_no, 'name' => $loan->client?->full_name]; @endphp
<div class="space-y-4" x-data="{
    asked: @js($asked), known: @js($known), way: @js(old('payment_method', $loan->payout_method ?? 'Cash')), provider: @js(old('payout_provider', '')), account: @js(old('payout_account', '')), name: @js(old('payout_name', '')),
    through: false, seen: null, looking: false,
    async look() {
        this.looking = true;
        try {
            const form = new FormData(this.$root.closest('form')), part = (this.$root.closest('form').action.match(/parts\/(\d+)\//) ?? [])[1];
            if (part) { form.set('part', part); }
            const answer = await fetch(@js(route('loans.look_at_account', $loan)), { method: 'POST', body: form, headers: { Accept: 'application/json' } }), data = await answer.json();
            this.seen = answer.ok ? data : { ok: false, message: data.message };
        } catch (error) { this.seen = { ok: false, message: 'ClickPesa could not be asked.' }; } finally { this.looking = false; }
    },
    init() { if (! this.account) { this.fill(); } },
    fill() {
        if (this.way === this.asked.method && this.asked.account) { this.provider = this.asked.provider ?? ''; this.account = this.asked.account; this.name = this.asked.name ?? this.known.name; return; }
        const phone = this.way === 'Mobile_Money';
        this.provider = (phone ? this.known.network : this.known.bank) ?? ''; this.account = (phone ? this.known.phone : this.known.number) ?? ''; this.name = this.way === 'Cash' ? '' : this.known.name ?? '';
    },
    get far() { return ['Bank', 'Mobile_Money'].includes(this.way); },
    get other() { return this.way !== 'On_Credit' && this.asked.method && (this.way !== this.asked.method || (this.way !== 'Cash' && this.asked.account && (this.provider !== (this.asked.provider ?? '') || this.account.replace(/\W/g, '') !== this.asked.account.replace(/\W/g, '')))) },
}">
    <div class="grid sm:grid-cols-2 gap-4">
        <div><label class="form-label" for="{{ $id }}_way">Paid out through <span class="req">*</span></label><x-form.select :id="$id.'_way'" name="payment_method" x-model="way" @change="fill()" required>@foreach(\App\Support\MoneyPlaces::METHODS as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach @if($seller)<option value="{{ \App\Services\GoodsLoans::LATER }}">Pay the seller later</option>@endif</x-form.select></div>
        <div x-show="way === 'Bank'" x-cloak><label class="form-label" for="{{ $id }}_bank">Bank of the {{ $whose }} <span class="req">*</span></label><select id="{{ $id }}_bank" name="payout_provider" class="kade-input" x-model="provider" :disabled="way !== 'Bank'" :required="way === 'Bank'">@include('partials._banks')</select></div>
        <div x-show="way === 'Mobile_Money'" x-cloak><label class="form-label" for="{{ $id }}_net">Network of the {{ $whose }} <span class="req">*</span></label><select id="{{ $id }}_net" name="payout_provider" class="kade-input" x-model="provider" :disabled="way !== 'Mobile_Money'" :required="way === 'Mobile_Money'">@include('partials._networks')</select></div>
        <template x-if="far"><div><label class="form-label" for="{{ $id }}_acc"><span x-text="way === 'Bank' ? 'Account number' : 'Phone number'"></span> <span class="req">*</span></label><input id="{{ $id }}_acc" name="payout_account" class="kade-input" maxlength="40" x-model="account" required></div></template>
        <template x-if="far"><div><label class="form-label" for="{{ $id }}_name">Name on the account <span class="req">*</span></label><input id="{{ $id }}_name" name="payout_name" class="kade-input" maxlength="120" x-model="name" required></div></template>
        @if($gatewayOn ?? false)
        <template x-if="far"><div class="sm:col-span-2 space-y-3">
            <label class="reg-option"><input type="checkbox" name="through_gateway" value="1" x-model="through" @change="seen = null"><span><b>Send it now from our ClickPesa account</b><small class="block text-gray-600">Leave it off when you already sent the money at the bank or by phone.</small></span></label>
            <div x-show="through" class="space-y-2">
                <button type="button" class="kade-btn kade-btn-outline kade-btn-sm" :disabled="looking || ! account || ! provider" @click="look()"><i class="ph ph-magnifying-glass" x-show="! looking"></i><span class="wheel" aria-hidden="true" x-show="looking" x-cloak></span> <span x-text="looking ? 'Asking…' : 'Whose account is it?'"></span></button>
                <template x-if="seen && seen.ok"><div class="notice" :class="seen.same ? 'notice-info' : 'notice-warning'"><span><strong x-text="seen.known ? seen.name : 'The name is not known'"></strong> <span x-text="(seen.known && ! seen.same ? 'This is another name than the one above. Write why below. ' : '') + 'TZS ' + Number(seen.amount).toLocaleString() + ' leaves, and the fee is TZS ' + Number(seen.fee).toLocaleString() + '.'"></span></span></div></template>
                <template x-if="seen && ! seen.ok"><div class="notice notice-danger"><span x-text="seen.message"></span></div></template>
            </div>
        </div></template>
        @endif
        <template x-if="far && ! through"><div class="sm:col-span-2"><label class="form-label" for="{{ $id }}_ref">Reference of the transfer <span class="req">*</span></label><input id="{{ $id }}_ref" name="payout_reference" class="kade-input" maxlength="100" value="{{ old('payout_reference') }}" required><p class="form-help">From the bank or the phone message. The same number is not taken twice.</p></div></template>
    </div>
    @if($seller)<p class="form-help" x-show="way === 'On_Credit'" x-cloak>{{ $seller->name }} gives the goods now. What we owe goes into Supplier Bills, to be paid within 30 days.</p>@endif
    <div class="notice notice-warning" x-show="other" x-cloak><span>This is not {{ $seller ? 'the account of the seller on the application' : 'where the application asked for the money' }}. Write why below.</span></div>
    <div x-show="other || (seen && seen.ok && ! seen.same) || @js($errors->has('payout_note'))" x-cloak><label class="form-label" for="{{ $id }}_note">Why it is sent there</label><input id="{{ $id }}_note" name="payout_note" class="kade-input" maxlength="255" value="{{ old('payout_note') }}"></div>
</div>
