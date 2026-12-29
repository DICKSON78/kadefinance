{{-- On the late loans page there is no $loan: the address is set when the form opens. --}}
<form method="POST" @isset($loan) action="{{ route('loans.follow_ups.store', $loan) }}" @endisset class="space-y-4">
    @csrf
    <div><label class="form-label" for="strategy">How <span class="req">*</span></label><x-form.select id="strategy" name="strategy" required>@foreach(\App\Models\Collection::WAYS as $way)<option value="{{ $way }}" @selected(old('strategy') === $way)>{{ $way }}</option>@endforeach</x-form.select></div>
    <div class="grid sm:grid-cols-2 gap-4">
        <div><label class="form-label" for="outcome">Result</label><x-form.select id="outcome" name="outcome"><option value="">Not said</option>@foreach(\App\Models\Collection::OUTCOMES as $outcome)<option value="{{ $outcome }}" @selected(old('outcome') === $outcome)>{{ $outcome }}</option>@endforeach</x-form.select></div>
        <div><label class="form-label" for="next_action_on">Next step on</label><x-form.input type="date" id="next_action_on" name="next_action_on" min="{{ today()->toDateString() }}" value="{{ old('next_action_on') }}" /></div>
    </div>
    <div><label class="form-label" for="last_action_note">What was said or found <span class="req">*</span></label><x-form.textarea id="last_action_note" name="last_action_note" rows="3" required>{{ old('last_action_note') }}</x-form.textarea></div>
    <fieldset class="grid sm:grid-cols-2 gap-4">
        <legend class="text-sm text-gray-600 mb-2">If the borrower promised to pay</legend>
        <div><label class="form-label" for="promise_date">By</label><x-form.input type="date" id="promise_date" name="promise_date" min="{{ today()->toDateString() }}" value="{{ old('promise_date') }}" /></div>
        <div><label class="form-label" for="promise_amount">Amount (TZS)</label><x-form.input type="number" id="promise_amount" name="promise_amount" min="1" value="{{ old('promise_amount') }}" /></div>
    </fieldset>
    <div class="flex justify-end gap-3"><button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('followUp')">Cancel</button><button type="submit" class="kade-btn kade-btn-primary">Save follow-up</button></div>
</form>
