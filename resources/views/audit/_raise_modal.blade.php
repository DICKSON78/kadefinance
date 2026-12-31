<x-modal id="raiseFinding" icon="ph-flag" title="Write a finding" subtitle="Management answers it, and you decide whether the answer is enough" size="lg"><form method="POST" action="{{ route('audit.findings.raise') }}" class="space-y-4">@csrf
    <input type="hidden" name="check_key" value="{{ $key ?? '' }}">
    <x-field label="What is wrong" name="af_title" required><x-form.input id="af_title" name="title" maxlength="200" value="{{ old('title', $title ?? '') }}" required /></x-field>
    <x-field label="What was seen" name="af_detail" required hint="Numbers of loans, receipts or journals, so that it can be found again"><x-form.textarea id="af_detail" name="detail" rows="5" maxlength="3000" required>{{ old('detail', $detail ?? '') }}</x-form.textarea></x-field>
    <x-field label="What should be done" name="af_advice"><x-form.textarea id="af_advice" name="advice" rows="2" maxlength="2000">{{ old('advice') }}</x-form.textarea></x-field>
    <div class="grid sm:grid-cols-3 gap-4">
        <x-field label="Risk" name="af_risk" required><x-form.select id="af_risk" name="risk" required>@foreach(array_keys(\App\Models\AuditFinding::RISKS) as $risk)<option @selected(old('risk', $risk_level ?? 'Medium') === $risk)>{{ $risk }}</option>@endforeach</x-form.select></x-field>
        <x-field label="Amount (TZS)" name="af_amount"><x-form.input type="number" id="af_amount" name="amount" min="0" step="0.01" value="{{ old('amount', ($amount ?? 0) > 0 ? $amount : '') }}" /></x-field>
        <x-field label="Answer by" name="af_by"><x-form.input type="date" id="af_by" name="answer_by" min="{{ today()->toDateString() }}" value="{{ old('answer_by', today()->addWeeks(2)->toDateString()) }}" /></x-field>
    </div>
    @include('insurer._buttons', ['modal' => 'raiseFinding', 'label' => 'Save finding'])</form></x-modal>
