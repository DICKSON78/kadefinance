<div class="grid sm:grid-cols-2 gap-4" x-data="{ amount: @js(old('amount', '')), months: @js(old('months', 1)) }">
    <div><label class="form-label" for="{{ $prefix }}_amount">Amount (TZS) <span class="req">*</span></label><x-form.input type="number" id="{{ $prefix }}_amount" name="amount" min="1000" step="1" x-model="amount" required /></div>
    <div><label class="form-label" for="{{ $prefix }}_months">Taken back over (months) <span class="req">*</span></label><x-form.input type="number" id="{{ $prefix }}_months" name="months" min="1" max="24" x-model="months" required /></div>
    <div><label class="form-label" for="{{ $prefix }}_first">First salary to take from <span class="req">*</span></label><x-form.input type="month" id="{{ $prefix }}_first" name="first_month" value="{{ old('first_month', today()->format('Y-m')) }}" required /></div>
    <p class="sm:col-span-2 form-help">Up to {{ $rules['advance_times'] }} months of basic salary, and at most {{ $rules['advance_part'] }}% of it taken back in one month.</p>
    <div class="self-end pb-2 text-sm" x-show="amount > 0 && months > 0"><span class="text-gray-600">Each month:</span> <strong x-text="'TZS ' + Math.ceil(amount / months).toLocaleString()"></strong></div>
    <div class="sm:col-span-2"><label class="form-label" for="{{ $prefix }}_reason">Reason</label><x-form.input id="{{ $prefix }}_reason" name="reason" value="{{ old('reason') }}" maxlength="255" /></div>
    <label class="sm:col-span-2 flex items-start gap-2 text-sm"><input type="checkbox" name="agreed" value="1" class="mt-1" required> <span>{{ $agreement }}</span></label>
</div>
