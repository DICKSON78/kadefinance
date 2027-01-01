@include('loans._vendor_fields', ['vendor' => $supplier])
<div class="grid sm:grid-cols-2 gap-4">
    <x-field label="VAT registration number (VRN)" name="vrn"><x-form.input id="vrn" name="vrn" maxlength="20" value="{{ old('vrn', $supplier?->vrn) }}" /></x-field>
    <x-field label="Tax usually kept back" name="withholding"><x-form.select id="withholding" name="withholding"><option value="">None</option>@foreach(\App\Services\Taxes::KINDS as $kind => [$name])<option value="{{ $kind }}" @selected(old('withholding', $supplier?->withholding) === $kind)>{{ $name }}</option>@endforeach</x-form.select></x-field>
</div>
