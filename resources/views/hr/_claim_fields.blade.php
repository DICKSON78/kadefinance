<div class="grid sm:grid-cols-2 gap-4">
    <div class="sm:col-span-2"><x-field label="What it was for" :name="$prefix.'_what'" required><x-form.input :id="$prefix.'_what'" name="description" maxlength="255" value="{{ old('description') }}" required /></x-field></div>
    <x-field label="Amount (TZS)" :name="$prefix.'_amount'" required><x-form.input type="number" :id="$prefix.'_amount'" name="amount" min="1" step="0.01" value="{{ old('amount') }}" required /></x-field>
    <x-field label="Date" :name="$prefix.'_date'" required><x-form.input type="date" :id="$prefix.'_date'" name="spent_on" max="{{ today()->toDateString() }}" value="{{ old('spent_on', today()->toDateString()) }}" required /></x-field>
    <div class="sm:col-span-2"><x-field label="Receipt" :name="$prefix.'_file'" hint="A photo or a PDF. Without a receipt the cost may not count for tax."><x-form.input type="file" :id="$prefix.'_file'" name="file" accept=".pdf,.jpg,.jpeg,.png,.webp" /></x-field></div>
</div>
