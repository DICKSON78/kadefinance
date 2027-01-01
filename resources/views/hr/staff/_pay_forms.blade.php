@php use App\Support\MoneyPlaces; @endphp
<x-modal id="newPay" icon="ph-trend-up" title="Change the salary" subtitle="{{ $employee->full_name }}, now TZS {{ number_format($employee->basic_salary) }}">
    <form method="POST" action="{{ route('hr.staff.pay', $employee) }}" class="space-y-4" x-data="{ amount: @js(old('basic_salary', '')), least: @js($least) }">@csrf
        <div class="grid sm:grid-cols-2 gap-4">
            <x-field label="New basic salary (TZS)" name="np_amount" required :error="$errors->first('basic_salary')"><x-form.input type="number" id="np_amount" name="basic_salary" min="1" step="0.01" x-model="amount" required /></x-field>
            <x-field label="From" name="np_from" required :error="$errors->first('effective_from')"><x-form.input type="date" id="np_from" name="effective_from" value="{{ old('effective_from', today()->startOfMonth()->toDateString()) }}" required /></x-field>
        </div>
        @if($least !== null)<p class="text-sm font-medium" style="color:#C8432B" x-show="amount > 0 && amount < least" x-cloak>The law fixes the lowest pay at TZS {{ number_format($least) }} a month for these hours.</p>@endif
        <x-field label="Reason" name="np_reason" required><x-form.input id="np_reason" name="reason" maxlength="255" placeholder="Yearly raise, promotion" value="{{ old('reason') }}" required /></x-field>
        <p class="text-sm text-gray-600">Salaries already approved stay as they are. If the raise began before them, the difference is added to the next salary.</p>
        @include('insurer._buttons', ['modal' => 'newPay', 'label' => 'Save'])
    </form>
</x-modal>
<x-modal id="newPlace" icon="ph-bank" title="Where the salary is paid" subtitle="The employee is told about the change">
    <form method="POST" action="{{ route('hr.staff.place', $employee) }}" class="space-y-4" x-data="{ how: @js(old('pay_method', $employee->pay_method)) }">@csrf
        <x-field label="Salary is paid by" name="pl_how" required><x-form.select id="pl_how" name="pay_method" x-model="how" required>@foreach(MoneyPlaces::METHODS as $key => $name)<option value="{{ $key }}">{{ $name }}</option>@endforeach</x-form.select></x-field>
        <fieldset class="grid sm:grid-cols-2 gap-4" x-show="how === 'Bank'" :disabled="how !== 'Bank'">
            @php $banks = collect(MoneyPlaces::of('Bank'))->values()->push($employee->bank_name)->filter()->unique(); @endphp
            <x-field label="Bank" name="pl_bank" required :error="$errors->first('bank_name')"><x-form.select id="pl_bank" name="bank_name" required><option value="">Choose the bank</option>@foreach($banks as $bank)<option @selected(old('bank_name', $employee->bank_name) === $bank)>{{ $bank }}</option>@endforeach</x-form.select></x-field>
            <x-field label="Branch" name="pl_branch"><x-form.input id="pl_branch" name="bank_branch" value="{{ old('bank_branch', $employee->bank_branch) }}" /></x-field>
            <div class="sm:col-span-2"><x-field label="Account number" name="pl_account" required :error="$errors->first('bank_account_no')"><x-form.input id="pl_account" name="bank_account_no" value="{{ old('bank_account_no', $employee->bank_account_no) }}" required /></x-field></div>
        </fieldset>
        <fieldset class="grid sm:grid-cols-2 gap-4" x-show="how === 'Mobile_Money'" :disabled="how !== 'Mobile_Money'" x-cloak>
            <x-field label="Network" name="pl_net" required :error="$errors->first('phone_network')"><x-form.select id="pl_net" name="phone_network" required><option value="">Choose the network</option>@foreach(MoneyPlaces::networks() as $code => $name)<option value="{{ $code }}" @selected(old('phone_network', $employee->phone_network) === $code)>{{ $name }}</option>@endforeach</x-form.select></x-field>
            <x-field label="Phone number" name="pl_phone" required :error="$errors->first('phone_money_no')"><x-form.input type="tel" id="pl_phone" name="phone_money_no" value="{{ old('phone_money_no', $employee->phone_money_no ?: $employee->phone) }}" required /></x-field>
        </fieldset>
        @include('insurer._buttons', ['modal' => 'newPlace', 'label' => 'Save'])
    </form>
</x-modal>
<x-modal id="newBenefit" icon="ph-house-line" title="Benefit that is taxed" subtitle="No money is paid, but its value is taxed with the salary" size="lg">
    <form method="POST" action="{{ route('hr.staff.benefits.store', $employee) }}" class="space-y-4" x-data="{ kind: @js(old('kind', 'House')) }">@csrf
        <div class="grid sm:grid-cols-3 gap-4">
            <x-field label="What is given" name="bn_kind" required><x-form.select id="bn_kind" name="kind" x-model="kind" required>@foreach(\App\Models\StaffBenefit::KINDS as $key => $name)<option value="{{ $key }}">{{ $name }}</option>@endforeach</x-form.select></x-field>
            <x-field label="First month" name="bn_first" required><x-form.input type="month" id="bn_first" name="first_month" value="{{ old('first_month', today()->format('Y-m')) }}" required /></x-field>
            <x-field label="Last month" name="bn_last" hint="Empty while it goes on"><x-form.input type="month" id="bn_last" name="last_month" value="{{ old('last_month') }}" /></x-field>
        </div>
        @foreach([
            'House' => ['market_rent' => 'Market rent a month (TZS)', 'employer_cost' => 'What the office pays for it a month (TZS)', 'rent_paid' => 'Rent the employee pays a month (TZS)'],
            'Car' => ['engine' => 'Engine size (cc)', 'made_in' => 'Year it was made'],
            'Loan' => ['balance' => 'Balance (TZS)', 'rate' => 'Interest the employee pays (% a year)', 'months' => 'Months it runs'],
            'Other' => ['value' => 'Value a month (TZS)'],
        ] as $kind => $asked)
            <fieldset class="grid sm:grid-cols-3 gap-4" x-show="kind === '{{ $kind }}'" :disabled="kind !== '{{ $kind }}'" x-cloak>
                @foreach($asked as $key => $label)<x-field :label="$label" :name="'bn_'.$key" required :error="$errors->first('details.'.$key)"><x-form.input type="number" :id="'bn_'.$key" name="details[{{ $key }}]" min="0" step="any" value="{{ old('details.'.$key) }}" required /></x-field>@endforeach
                @if($kind === 'Loan' && $loanRate === null)<p class="sm:col-span-3 text-sm text-gray-600">Write the statutory interest rate in <a href="{{ route('hr.setup') }}" class="underline">Setup</a> first. Until then a loan is not taxed.</p>@endif
            </fieldset>
        @endforeach
        <x-field label="Details" name="bn_text"><x-form.input id="bn_text" name="description" maxlength="255" value="{{ old('description') }}" ::required="kind === 'Other'" /></x-field>
        @include('insurer._buttons', ['modal' => 'newBenefit', 'label' => 'Add'])
    </form>
</x-modal>
@if($open = match (true) { $errors->hasAny(['basic_salary', 'effective_from']) => 'newPay', $errors->hasAny(['bank_name', 'bank_account_no', 'phone_network', 'phone_money_no']) => 'newPlace', $errors->has('details.*') || $errors->has('kind') => 'newBenefit', $errors->has('loan_no') => 'addLoan', default => null })<script>document.addEventListener('DOMContentLoaded', () => openModal('{{ $open }}'));</script>@endif
