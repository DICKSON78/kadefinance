{{-- The group a form is about: written in when only one is meant. --}}
@if($chosen)
    <input type="hidden" name="group_id" value="{{ $chosen->id }}">
@else
    <x-field label="Group" name="group_id" required :error="$errors->first('group_id')"><x-form.select name="group_id" required><option value="">Choose a group</option>@foreach($groups as $item)<option value="{{ $item->id }}" @selected((int) old('group_id') === $item->id)>{{ $item->name }}</option>@endforeach</x-form.select></x-field>
@endif
