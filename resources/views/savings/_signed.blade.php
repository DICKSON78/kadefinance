{{-- Who signs for money that leaves an account with more than one owner. --}}
@if($account->kind !== 'single')
    <fieldset><legend class="form-label">Who signed <span class="req">*</span></legend>
        <p class="text-xs text-gray-600 mb-2">{{ $account->signs_needed }} must sign</p>
        <div class="space-y-2">@foreach($account->signers() as $id => $name)<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="signed_by[]" value="{{ $id }}" class="rounded"> {{ $name }}</label>@endforeach</div>
    </fieldset>
@endif
