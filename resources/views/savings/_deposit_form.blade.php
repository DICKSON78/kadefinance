{{-- Opening a fixed or a recurring deposit. $kind is 'fixed' or 'recurring'. --}}
@php
    use App\Models\FixedDeposit;
    use App\Models\RecurringDeposit;
    $fixed = $kind === 'fixed';
    $start = [
        'client' => (string) old('client_id', request('client')), 'product' => (string) old('product_id', $products->first()?->id), 'amount' => (string) old($fixed ? 'principal_amount' : 'installment_amount'),
        'count' => (string) old($fixed ? 'tenor_days' : 'total_installments'), 'rate' => (string) old('interest_rate'), 'from' => old('start_date', today()->toDateString()), 'every' => old('installment_frequency', 'monthly'),
        'pays' => old('payment_method', 'Cash'), 'account' => (string) old('savings_account_id'), 'maturity' => old('at_maturity', 'wait'), 'interest' => old('interest_every', 'end'), 'auto' => (bool) old('auto_pay'), 'before' => (bool) old('brought_over'),
    ];
    $list = $products->mapWithKeys(fn ($product) => [$product->id => ['name' => $product->name, 'rate' => (float) $product->interest_rate, 'compounding' => $product->compounding ?? 'none', 'steps' => $product->rateSteps->map->only(['from_days', 'from_amount', 'rate'])->values()]]);
    $owned = $accounts->groupBy('client_id')->map(fn ($rows) => $rows->map(fn ($account) => ['id' => (string) $account->id, 'name' => $account->account_no.', TZS '.number_format($account->balance)])->values());
    $setsRates = auth()->user()->can('savings.products');
@endphp
<form method="POST" action="{{ route($fixed ? 'savings.fixed_deposits.store' : 'savings.recurring_deposits.store') }}" x-data="depositForm(@js($start), @js($list), @js($owned), @js($fixed))">
    @csrf
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">
        <div class="lg:col-span-2 min-w-0"><x-steps top save="Open deposit" drafts>
            <x-section icon="ph-signature" title="Deposit">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <x-field label="Client" name="client_id" required :error="$errors->first('client_id')"><x-form.select id="client_id" name="client_id" x-model="f.client" @change="f.account = ''" required><option value="">Select client...</option>@foreach($clients as $client)<option value="{{ $client->id }}">{{ $client->full_name }}, {{ $client->client_no }}</option>@endforeach</x-form.select></x-field>
                    <x-field label="Product" name="product_id" hint="Without one you write the rate yourself"><x-form.select id="product_id" name="product_id" x-model="f.product"><option value="">No product</option>@foreach($products as $product)<option value="{{ $product->id }}">{{ $product->name }}</option>@endforeach</x-form.select></x-field>
                    @if($fixed)
                        <x-field label="Amount (TZS)" name="principal_amount" required :error="$errors->first('principal_amount')"><x-form.input type="number" id="principal_amount" name="principal_amount" x-model="f.amount" required min="5000" step="any" placeholder="1000000" /></x-field>
                        <x-field label="For how many days" name="tenor_days" required :error="$errors->first('tenor_days')"><x-form.input type="number" id="tenor_days" name="tenor_days" x-model="f.count" required min="7" max="7300" placeholder="365" /></x-field>
                    @else
                        <x-field label="Paid each time (TZS)" name="installment_amount" required :error="$errors->first('installment_amount')"><x-form.input type="number" id="installment_amount" name="installment_amount" x-model="f.amount" required min="1000" step="any" placeholder="50000" /></x-field>
                        <x-field label="How often" name="installment_frequency"><x-form.select id="installment_frequency" name="installment_frequency" x-model="f.every">@foreach(RecurringDeposit::EVERY as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</x-form.select></x-field>
                        <x-field label="How many times" name="total_installments" required :error="$errors->first('total_installments')"><x-form.input type="number" id="total_installments" name="total_installments" x-model="f.count" required min="3" max="520" placeholder="12" /></x-field>
                    @endif
                    <div @if(! $setsRates) x-show="! f.product" @endif><x-field label="Interest rate (% a year)" name="interest_rate" :hint="$setsRates ? 'Leave empty to use the rate of the product' : null" :error="$errors->first('interest_rate')"><x-form.input type="number" id="interest_rate" name="interest_rate" x-model="f.rate" min="0" max="100" step="any" /></x-field></div>
                    <x-field label="Start date" name="start_date"><x-form.input type="date" id="start_date" name="start_date" x-model="f.from" ::min="f.before ? null : '{{ today()->subDays(\App\Services\TermDeposits::DAYS_BACK)->toDateString() }}'" max="{{ ($fixed ? today() : today()->addMonth())->toDateString() }}" /></x-field>
                    @if($fixed && $setsRates)<label class="flex items-center gap-3 text-sm text-gray-600 cursor-pointer self-end pb-3"><input type="checkbox" name="brought_over" value="1" class="rounded" x-model="f.before"> It already ran before we used this system. No money moves now</label>@endif
                </div>
            </x-section>
            <x-section icon="ph-arrows-left-right" title="Money in and out">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    @if($fixed)<div x-show="! f.before"><x-field label="Paid in" name="payment_method" required><x-form.select id="payment_method" name="payment_method" x-model="f.pays"><option value="Cash">Cash</option><option value="Bank">Bank</option><option value="Mobile_Money">Mobile Money</option><option value="Savings">From their savings</option></x-form.select></x-field></div>
                        <template x-if="! f.before && ['Bank', 'Mobile_Money'].includes(f.pays)"><x-field label="Reference of the payment" name="reference" hint="The number the bank or phone company gave it" required :error="$errors->first('reference')"><x-form.input id="reference" name="reference" maxlength="100" value="{{ old('reference') }}" required /></x-field></template>@endif
                    <x-field label="Savings account of the client" name="savings_account_id" :error="$errors->first('savings_account_id')"><x-form.select id="savings_account_id" name="savings_account_id" x-model="f.account"><option value="">None</option><template x-for="account in accounts[f.client] ?? []" :key="account.id"><option :value="account.id" x-text="account.name" :selected="account.id === f.account"></option></template></x-form.select></x-field>
                    @if($fixed)<x-field label="Interest is paid" name="interest_every" hint="On the way it goes to their savings"><x-form.select id="interest_every" name="interest_every" x-model="f.interest">@foreach(FixedDeposit::INTEREST_EVERY as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</x-form.select></x-field>@endif
                    <x-field label="On the last day" name="at_maturity"><x-form.select id="at_maturity" name="at_maturity" x-model="f.maturity">@foreach($fixed ? FixedDeposit::AT_MATURITY : \Illuminate\Support\Arr::only(FixedDeposit::AT_MATURITY, ['wait', 'savings']) as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</x-form.select></x-field>
                    @unless($fixed)<label class="md:col-span-2 flex items-center gap-3 text-sm text-gray-600 cursor-pointer"><input type="checkbox" name="auto_pay" value="1" class="rounded" x-model="f.auto"> Take each contribution from their savings when it is due</label>@endunless
                </div>
            </x-section>
        </x-steps></div>
        <div class="card lg:sticky lg:top-24">
            <div class="card-header"><h3 class="font-semibold text-gray-900">What the client gets</h3></div>
            <dl class="card-body text-sm divide-y divide-[#EDF0F9] [&>div]:flex [&>div]:justify-between [&>div]:gap-4 [&>div]:py-2.5 [&_dt]:text-gray-600 [&_dd]:font-semibold [&_dd]:tabular-nums [&_dd]:text-right">
                <div><dt>Interest rate</dt><dd x-text="result.rate + '% a year'"></dd></div>
                <div><dt>{{ $fixed ? 'Put in' : 'Put in altogether' }}</dt><dd x-text="money(result.principal)"></dd></div>
                <div><dt>Interest</dt><dd x-text="money(result.interest)"></dd></div>
                @if(($taxRate = \App\Services\InterestTaxes::rate((int) \App\Support\Tenant::currentId())) > 0)<div><dt>Tax of {{ $taxRate }}%</dt><dd x-text="money(Math.round(result.interest * {{ $taxRate }} / 100))"></dd></div>@endif
                <div><dt>Last day</dt><dd x-text="result.last"></dd></div>
            </dl>
        </div>
    </div>
</form>
@push('scripts')
<script>
    function depositForm(f, products, accounts, fixed) {
        const months = { monthly: 1, quarterly: 3, annually: 12 };
        const days = (from, to) => Math.max(0, Math.round((to - from) / 86400000));
        const addMonths = (date, count) => { const last = new Date(Date.UTC(date.getUTCFullYear(), date.getUTCMonth() + count + 1, 0)).getUTCDate(); return new Date(Date.UTC(date.getUTCFullYear(), date.getUTCMonth() + count, Math.min(date.getUTCDate(), last))); };
        const addDays = (date, count) => new Date(date.getTime() + count * 86400000);
        // The same sum as App\Support\DepositInterest.
        const earned = (amount, rate, from, to, compounding) => {
            let worth = amount, day = from;
            const step = months[compounding] ?? 0;
            for (let count = 1; step && addMonths(from, step * count) <= to; count++) { worth *= 1 + rate / 100 * step / 12; day = addMonths(from, step * count); }
            return worth * (1 + rate / 100 * days(day, to) / 365) - amount;
        };
        return {
            f, accounts,
            money: value => 'TZS ' + Math.round(value).toLocaleString(),
            get result() {
                const amount = parseFloat(this.f.amount) || 0, count = parseInt(this.f.count) || 0, product = products[this.f.product];
                const from = new Date((this.f.from || new Date().toISOString().slice(0, 10)) + 'T00:00:00Z');
                const due = number => this.f.every === 'weekly' ? addDays(from, number * 7) : addMonths(from, number * (this.f.every === 'quarterly' ? 3 : 1));
                const to = fixed ? addDays(from, count) : due(count);
                const principal = fixed ? amount : amount * count;
                const step = (product?.steps ?? []).filter(s => s.from_days <= days(from, to) && s.from_amount <= principal).sort((a, b) => b.from_days - a.from_days || b.from_amount - a.from_amount)[0];
                const rate = this.f.rate !== '' ? parseFloat(this.f.rate) || 0 : (step?.rate ?? product?.rate ?? 0);
                const compounding = fixed && this.f.interest !== 'end' ? 'none' : product?.compounding ?? 'none';
                let interest = 0;
                if (fixed) { interest = earned(amount, rate, from, to, compounding); } else { for (let number = 0; number < Math.min(count, 520); number++) { interest += earned(amount, rate, due(number), to, compounding); } }
                return { rate, principal, interest, last: count > 0 ? to.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric', timeZone: 'UTC' }) : '' };
            },
        };
    }
</script>
@endpush
