@if($answer?->is_agreed)
    <section class="card p-5 mb-4"><p class="font-semibold flex items-center gap-2"><i class="ph ph-seal-check text-xl text-green-700"></i> {{ __('You agreed to this loan on :date.', ['date' => $answer->answered_at->format('d/m/Y H:i')]) }}</p><p class="text-sm text-gray-600 mt-1">{{ __('Number of your answer: :code', ['code' => $answer->code]) }}</p></section>
@else
    <section class="card p-5 mb-4">
        <h2 class="font-semibold text-lg">{{ __('Your loan was approved') }}</h2>
        <p class="text-sm text-gray-600 mb-3">{{ $answer ? __('You said that you do not want it. You can still agree.') : __('Read the terms. The money is paid out after you agree.') }}</p>
        <dl class="divide-y divide-gray-100 text-sm">@foreach($terms as $name => $value)<div class="flex justify-between gap-4 py-2"><dt class="text-gray-600">{{ __($name) }}</dt><dd class="font-medium text-right">{{ app(\App\Services\LoanOffers::class)->say($value) }}</dd></div>@endforeach</dl>
        <form method="POST" action="{{ route('portal.offer', [$institution->code, $loan->id]) }}" class="mt-4 pt-4 border-t border-gray-100 space-y-4">@csrf<input type="hidden" name="seen" value="{{ $mark }}"><input type="hidden" name="answer" value="yes">
            <label class="flex items-start gap-3 text-sm"><input type="checkbox" name="agreed" value="1" class="mt-1" required><span>{{ __('I have read these terms and I agree to pay the loan back as they say.') }}</span></label>
            <button type="submit" class="kade-btn kade-btn-primary w-full justify-center py-3">{{ __('I agree') }}</button></form>
        @unless($answer)<details class="mt-3"><summary class="text-sm cursor-pointer py-2">{{ __('I do not want this loan') }}</summary><form method="POST" action="{{ route('portal.offer', [$institution->code, $loan->id]) }}" class="mt-3 space-y-3">@csrf<input type="hidden" name="seen" value="{{ $mark }}"><input type="hidden" name="answer" value="no"><x-field :label="__('Why')" name="reason"><x-form.input id="reason" name="reason" maxlength="255" /></x-field><button type="submit" class="kade-btn kade-btn-outline">{{ __('Send') }}</button></form></details>@endunless
    </section>
@endif
