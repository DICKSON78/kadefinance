@php $key = $rule?->id ?? 'new'; @endphp
<x-field label="Name" :name="'name_'.$key" required><x-form.input :id="'name_'.$key" name="name" value="{{ $rule?->name }}" placeholder="e.g. First reminder" required /></x-field>
<div class="grid grid-cols-3 gap-3">
    <x-field label="From day" :name="'from_'.$key" required><x-form.input type="number" :id="'from_'.$key" name="from_days" min="1" value="{{ $rule?->from_days ?? 1 }}" required /></x-field>
    <x-field label="To day" :name="'to_'.$key" required><x-form.input type="number" :id="'to_'.$key" name="to_days" min="1" value="{{ $rule?->to_days ?? 30 }}" required /></x-field>
    <x-field label="Every (days)" :name="'every_'.$key" required><x-form.input type="number" :id="'every_'.$key" name="every_days" min="1" value="{{ $rule?->every_days ?? 7 }}" required /></x-field>
</div>
<div class="grid sm:grid-cols-2 gap-3">
    <x-field label="Send by" :name="'channel_'.$key" required><x-form.select :id="'channel_'.$key" name="channel">@foreach(\App\Models\DunningRule::CHANNELS as $value => $label)<option value="{{ $value }}" @selected($rule?->channel === $value)>{{ $label }}</option>@endforeach</x-form.select></x-field>
    <x-field label="Loan product" :name="'product_'.$key"><x-form.select :id="'product_'.$key" name="loan_product_id"><option value="">All products</option>@foreach($products as $product)<option value="{{ $product->id }}" @selected($rule?->loan_product_id === $product->id)>{{ $product->name }}</option>@endforeach</x-form.select></x-field>
</div>
@include('partials.message-box', ['id' => 'message_'.$key, 'value' => $rule?->message ?? 'Dear {name}, {amount_late} of your loan {loan_no} is {days_late} days late. Please pay today. {institution}', 'max' => 600])
