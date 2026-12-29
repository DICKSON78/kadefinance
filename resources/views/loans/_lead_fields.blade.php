@php $was = fn (string $field, mixed $start = null) => old($field, $lead?->$field ?? $start); @endphp
<div class="grid sm:grid-cols-2 gap-4">
    <x-field label="First name" name="first_name" required><x-form.input id="first_name" name="first_name" maxlength="255" :value="$was('first_name')" required /></x-field>
    <x-field label="Last name" name="last_name" required><x-form.input id="last_name" name="last_name" maxlength="255" :value="$was('last_name')" required /></x-field>
    <x-field label="Phone" name="phone" required><x-form.input id="phone" name="phone" maxlength="20" :value="$was('phone')" required /></x-field>
    <x-field label="Email" name="email"><x-form.input type="email" id="email" name="email" maxlength="255" :value="$was('email')" /></x-field>
    <x-field label="Loan wanted" name="product_id"><x-form.select id="product_id" name="product_id"><option value="">Not known</option>@foreach($products as $one)<option value="{{ $one->id }}" @selected($was('product_id') == $one->id)>{{ $one->name }}</option>@endforeach</x-form.select></x-field>
    <x-field label="Amount (TZS)" name="amount"><x-form.input type="number" id="amount" name="amount" min="1000" step="any" :value="$was('amount')" /></x-field>
    <x-field label="Installments" name="tenor"><x-form.input type="number" id="tenor" name="tenor" min="1" max="600" :value="$was('tenor')" /></x-field>
    <x-field label="Purpose" name="purpose"><x-form.input id="purpose" name="purpose" maxlength="255" :value="$was('purpose')" /></x-field>
    <x-field label="How they came" name="source" required><x-form.select id="source" name="source" required>@foreach(\App\Models\Lead::SOURCES as $value => $label)<option value="{{ $value }}" @selected($was('source', 'Office') === $value)>{{ $label }}</option>@endforeach</x-form.select></x-field>
    @if($originators->isNotEmpty())<x-field label="Brought by" name="originator_id"><x-form.select id="originator_id" name="originator_id"><option value="">Nobody</option>@foreach($originators as $one)<option value="{{ $one->id }}" @selected($was('originator_id') == $one->id)>{{ $one->name }}</option>@endforeach</x-form.select></x-field>@endif
    <x-field label="Followed by" name="assigned_to"><x-form.select id="assigned_to" name="assigned_to"><option value="">Nobody yet</option>@foreach($officers as $one)<option value="{{ $one->id }}" @selected($was('assigned_to', $lead ? null : auth()->id()) == $one->id)>{{ $one->name }}</option>@endforeach</x-form.select></x-field>
    @if($branches->isNotEmpty())<x-field label="Branch" name="branch_id"><x-form.select id="branch_id" name="branch_id"><option value="">Any</option>@foreach($branches as $one)<option value="{{ $one->id }}" @selected($was('branch_id', $lead ? null : auth()->user()->branch_id) == $one->id)>{{ $one->name }}</option>@endforeach</x-form.select></x-field>@endif
    <x-field label="Talk again on" name="follow_up_on"><x-form.input type="date" id="follow_up_on" name="follow_up_on" :value="old('follow_up_on', $lead?->follow_up_on?->toDateString())" /></x-field>
</div>
