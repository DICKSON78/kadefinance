{{-- Who may get a loan and how much: $ladder from LoanLadder::formValues(). On Lending Limits and in Settings. --}}
<div class="grid sm:grid-cols-2 gap-5">
    @foreach([
        'ladder_profile' => ['Profile needed for a loan (%)', 100, 'Ten essential things count, such as the ID, the address, next of kin and photos. 0 turns it off.'],
        'ladder_complete' => ['Profile needed for a larger loan (%)', 100, 'Below it, the borrower gets the same amount as before.'],
        'ladder_first' => ['A new borrower starts with (TZS)', 1000000000, 'The most for a first loan. 0 means no limit and no steps.'],
        'ladder_growth' => ['One step up is (%)', 200, 'For each thing below, and after every loan repaid on time. The offers under Next Loans use it too.'],
        'ladder_saves' => ['Starts a step higher with savings of (%)', 100, 'Of the starting amount. 0 leaves it out.'],
        'ladder_months' => ['Starts a step higher after (months)', 120, 'As a client. 0 leaves it out. A complete profile is a step too.'],
    ] as $key => [$label, $most, $hint])
        <x-field :label="$label" :name="$key" required :hint="$hint" :error="$errors->first($key)"><x-form.input type="number" :id="$key" :name="$key" min="0" :max="$most" :step="$key === 'ladder_first' ? 'any' : 1" :value="old($key, $ladder[$key])" required /></x-field>
    @endforeach
    <x-field label="A second loan while one is open" name="ladder_repeat" required :error="$errors->first('ladder_repeat')"><x-form.select id="ladder_repeat" name="ladder_repeat">@foreach(\App\Services\LoanLadder::REPEATS as $value => $label)<option value="{{ $value }}" @selected(old('ladder_repeat', $ladder['ladder_repeat']) === $value)>{{ $label }}</option>@endforeach</x-form.select></x-field>
</div>
