{{-- When, how long, and what happens to interest. Used for one loan and for many. --}}
<div class="grid grid-cols-2 sm:grid-cols-3 gap-4">
    <div class="col-span-2 sm:col-span-1"><x-field label="From" name="starts_on" required><x-form.input type="date" id="starts_on" name="starts_on" value="{{ old('starts_on', today()->toDateString()) }}" required /></x-field></div>
    <x-field label="For" name="length" required><x-form.input type="number" id="length" name="length" min="1" max="366" value="{{ old('length', 2) }}" required /></x-field>
    <x-field label="Counted in" name="unit"><x-form.select id="unit" name="unit">@foreach(\App\Models\LoanPause::UNITS as $unit)<option value="{{ $unit }}" @selected(old('unit', 'months') === $unit)>{{ ucfirst($unit) }}</option>@endforeach</x-form.select></x-field>
</div>
<x-field label="Interest for that time" name="interest" required><x-form.select id="interest" name="interest" required><option value="free">None</option><option value="charged" @selected(old('interest') === 'charged')>Charged, spread over the installments that are left</option></x-form.select></x-field>
<x-field label="Reason" name="pause_reason" required><x-form.input id="pause_reason" name="reason" maxlength="255" value="{{ old('reason') }}" placeholder="e.g. Floods, closed fishing season" required /></x-field>
<label class="flex items-start gap-2.5 text-sm"><input type="checkbox" name="distress" value="1" class="mt-0.5" @checked(old('distress'))><span>The borrower is in financial trouble<span class="block text-gray-600">Then it counts as a restructure, and the loan stays Substandard until four installments are paid.</span></span></label>
<p class="text-sm text-gray-600">Installments due from the first day on move by that time. Installments that were already late stay late.</p>
