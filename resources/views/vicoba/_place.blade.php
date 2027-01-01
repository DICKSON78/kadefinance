{{-- Where the money is put, or taken from, and the number that proves it. --}}
<x-field :label="$label ?? 'Put in'" name="place"><x-form.select name="place">@foreach(\App\Models\VicobaTransfer::OWN as $place)<option value="{{ $place }}" @selected(old('place') === $place)>{{ \App\Models\VicobaTransfer::PLACES[$place] }}</option>@endforeach</x-form.select></x-field>
<x-field label="Slip or message number" name="reference"><x-form.input name="reference" :value="old('reference')" maxlength="80" /></x-field>
