@php
    $key = $form?->id ?? 'new';
    $rows = $form ? $form->fields->map(fn ($field) => ['id' => $field->id, 'label' => $field->label, 'type' => $field->type, 'choices' => implode(', ', $field->choices ?? []), 'must' => $field->is_required])->all() : [['id' => '', 'label' => '', 'type' => 'text', 'choices' => '', 'must' => false]];
@endphp
<div x-data="{ kind: @js($form?->kind ?? 'client'), rows: @js($rows).map((row, i) => ({ ...row, key: i })), next: 100 }" class="space-y-4">
    <div class="grid sm:grid-cols-2 gap-4">
        <x-field label="Name of the form" :name="'form_name_'.$key" required><x-form.input :id="'form_name_'.$key" name="name" value="{{ $form?->name }}" placeholder="e.g. House visit" maxlength="100" required /></x-field>
        <div><label class="form-label" for="kind_{{ $key }}">Asked about</label><select id="kind_{{ $key }}" name="kind" class="kade-input" x-model="kind" @disabled($form)>@foreach(\App\Models\ExtraForm::KINDS as $value => [$label])<option value="{{ $value }}">{{ $label }}</option>@endforeach</select></div>
        <div x-show="kind === 'client' || kind === 'loan'"><label class="form-label" for="step_{{ $key }}">Must be filled in</label><select id="step_{{ $key }}" name="needed_at" class="kade-input"><option value="">Never</option>@foreach(\App\Models\ExtraForm::STEPS as $value => $label)<option value="{{ $value }}" @selected($form?->needed_at === $value) @if($value === 'loan.apply') x-bind:disabled="kind === 'loan'" @endif>{{ $label }}</option>@endforeach</select></div>
        <div x-show="kind === 'client' || kind === 'loan'"><label class="form-label" for="product_{{ $key }}">Loan product</label><select id="product_{{ $key }}" name="loan_product_id" class="kade-input"><option value="">All products</option>@foreach($products as $product)<option value="{{ $product->id }}" @selected($form?->loan_product_id === $product->id)>{{ $product->name }}</option>@endforeach</select></div>
    </div>
    <label class="flex items-center gap-3 text-sm"><input type="checkbox" name="many" value="1" @checked($form?->many)> Can be filled in more than once, such as a list of children</label>
    <div class="space-y-3">
        <p class="form-label">Questions</p>
        <template x-for="(row, i) in rows" :key="row.key"><div class="rounded-lg border border-gray-200 p-3 space-y-2">
            <input type="hidden" :name="`fields[${i}][id]`" :value="row.id">
            <div class="grid sm:grid-cols-[1fr_10rem] gap-2"><input :name="`fields[${i}][label]`" x-model="row.label" class="kade-input" maxlength="150" placeholder="Question" aria-label="Question" required>
                <select :name="`fields[${i}][type]`" x-model="row.type" class="kade-input" aria-label="Kind of answer">@foreach(\App\Models\ExtraField::TYPES as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select></div>
            <input x-show="row.type === 'choice'" :name="`fields[${i}][choices]`" x-model="row.choices" :required="row.type === 'choice'" class="kade-input" placeholder="Answers, with a comma between them" aria-label="Answers to choose from">
            <div class="flex items-center justify-between gap-3"><label class="flex items-center gap-2 text-sm"><input type="checkbox" :name="`fields[${i}][is_required]`" value="1" x-model="row.must"> Must be answered</label><button type="button" class="kade-btn kade-btn-outline kade-btn-xs" x-show="rows.length > 1" @click="rows.splice(i, 1)">Remove</button></div>
        </div></template>
        <button type="button" class="kade-btn kade-btn-outline kade-btn-sm" @click="rows.push({ id: '', label: '', type: 'text', choices: '', must: false, key: next++ })"><i class="ph ph-plus"></i> Add question</button>
    </div>
</div>
