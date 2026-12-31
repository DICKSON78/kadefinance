{{-- What differs between savings accounts and deposits for a set time. --}}
<div x-show="type !== 'savings'" x-cloak>
    <x-section icon="ph-stairs" title="Interest by time and amount" subtitle="A deposit gets the longest step it reaches, then the largest amount. Without steps it gets the rate above.">
        <div class="space-y-3">
            <template x-for="(step, index) in steps" :key="index">
                <div class="grid grid-cols-[1fr_1fr_1fr_auto] gap-2 items-end">
                    <label class="text-xs text-gray-600">From days<input type="number" min="0" class="kade-input mt-1" :name="`steps[${index}][from_days]`" x-model="step.from_days"></label>
                    <label class="text-xs text-gray-600">Amount from<input type="number" min="0" step="any" class="kade-input mt-1" :name="`steps[${index}][from_amount]`" x-model="step.from_amount"></label>
                    <label class="text-xs text-gray-600">% a year<input type="number" min="0" max="100" step="any" class="kade-input mt-1" :name="`steps[${index}][rate]`" x-model="step.rate"></label>
                    <button type="button" class="kade-icon-btn kade-icon-btn-gray mb-1.5" aria-label="Take this step away" @click="steps.splice(index, 1)"><i class="ph ph-x"></i></button>
                </div>
            </template>
            <button type="button" class="kade-btn kade-btn-outline kade-btn-sm" x-show="steps.length < 30" @click="steps.push({ from_days: '', from_amount: 0, rate: '' })"><i class="ph ph-plus"></i> Add a step</button>
        </div>
    </x-section>
    <x-section icon="ph-hourglass-medium" title="Time and early end">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
            <x-field label="Shortest time (days)" name="min_days" :error="$errors->first('min_days')"><x-form.input type="number" id="min_days" name="min_days" min="1" value="{{ old('min_days', $product->min_days) }}" /></x-field>
            <x-field label="Longest time (days)" name="max_days" :error="$errors->first('max_days')"><x-form.input type="number" id="max_days" name="max_days" min="1" value="{{ old('max_days', $product->max_days) }}" /></x-field>
            <x-field label="Interest is added to the amount" name="compounding" hint="So that it earns interest too"><x-form.select id="compounding" name="compounding">@foreach(\App\Support\DepositInterest::COMPOUNDING as $value => $label)<option value="{{ $value }}" @selected(old('compounding', $product->compounding ?? 'none') === $value)>{{ $label }}</option>@endforeach</x-form.select></x-field>
            <x-field label="A deposit closed early earns" name="early_rate"><x-form.select id="early_rate" name="early_rate"><option value="agreed" @selected(old('early_rate', $product->early_rate ?? 'agreed') === 'agreed')>The agreed rate</option><option value="held" @selected(old('early_rate', $product->early_rate) === 'held')>The rate of the days it was held</option></x-form.select></x-field>
            <x-field label="Taken off that rate (% a year)" name="early_cut" hint="For example 2: a rate of 10% becomes 8%" :error="$errors->first('early_cut')"><x-form.input type="number" id="early_cut" name="early_cut" min="0" max="100" step="any" value="{{ old('early_cut', (float) $product->early_cut) }}" /></x-field>
            <div x-show="type === 'recurring_deposit'"><x-field label="Days of grace for a contribution" name="grace_days"><x-form.input type="number" id="grace_days" name="grace_days" min="0" max="365" value="{{ old('grace_days', (int) $product->grace_days) }}" /></x-field></div>
            <div x-show="type === 'recurring_deposit'"><x-field label="Fee for a late contribution (TZS)" name="missed_fee" hint="0 takes none"><x-form.input type="number" id="missed_fee" name="missed_fee" min="0" step="any" value="{{ old('missed_fee', (float) $product->missed_fee) }}" /></x-field></div>
        </div>
    </x-section>
</div>
<div x-show="type === 'savings'" x-cloak x-data="{ compulsory: @js((bool) old('is_compulsory', $product->exists ? $product->is_compulsory : $onlyCompulsory)) }">
    <x-section icon="ph-scales" title="Savings that come with a loan" subtitle="The law wants them in a bank account of their own, not lent out, and given back when the loan is paid">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-5 items-end">
            <label class="flex items-center gap-3 text-sm text-gray-600 cursor-pointer pb-3"><input type="checkbox" name="is_compulsory" value="1" class="rounded" x-model="compulsory"> Compulsory savings. They stay until the loan is paid</label>
            <div x-show="compulsory"><x-field label="Bank account that holds them" name="kept_in_id" :hint="$banks->isEmpty() ? 'Add the bank account under Accounting first' : null"><x-form.select id="kept_in_id" name="kept_in_id"><option value="">Not chosen</option>@foreach($banks as $bank)<option value="{{ $bank->id }}" @selected((int) old('kept_in_id', $product->kept_in_id) === $bank->id)>{{ $bank->name }}</option>@endforeach</x-form.select></x-field></div>
        </div>
    </x-section>
</div>
<div x-show="type === 'savings'" x-cloak>
    <x-section icon="ph-clock-countdown" title="By itself and below zero">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
            <x-field label="Most an account may go below zero (TZS)" name="overdraft_max" hint="Each account still needs its own limit. 0 allows none" :error="$errors->first('overdraft_max')"><x-form.input type="number" id="overdraft_max" name="overdraft_max" min="0" step="any" value="{{ old('overdraft_max', (float) $product->overdraft_max) }}" /></x-field>
            <x-field label="Interest on days below zero (% a year)" name="overdraft_rate" :error="$errors->first('overdraft_rate')"><x-form.input type="number" id="overdraft_rate" name="overdraft_rate" min="0" max="100" step="any" value="{{ old('overdraft_rate', (float) $product->overdraft_rate) }}" /></x-field>
            <x-field label="Dormant after (days without use)" name="dormant_days" hint="Empty means {{ \App\Models\SavingsAccount::DORMANT_DAYS }}, as the law says" :error="$errors->first('dormant_days')"><x-form.input type="number" id="dormant_days" name="dormant_days" min="1" value="{{ old('dormant_days', $product->dormant_days) }}" /></x-field>
            <x-field label="Unclaimed after (days without use)" name="unclaimed_days" hint="The money moves to its own account until the owner comes. Empty never does this" :error="$errors->first('unclaimed_days')"><x-form.input type="number" id="unclaimed_days" name="unclaimed_days" min="365" value="{{ old('unclaimed_days', $product->unclaimed_days) }}" /></x-field>
            <label class="md:col-span-2 flex items-center gap-3 text-sm text-gray-600 cursor-pointer"><input type="checkbox" name="posts_itself" value="1" class="rounded" @checked(old('posts_itself', $product->exists ? $product->posts_itself : true))> Add interest by itself in the night after each period ends</label>
        </div>
    </x-section>
</div>
