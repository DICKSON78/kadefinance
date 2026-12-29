{{-- Members to choose from. --}}
@php $several = $people->pluck('group_id')->unique()->count() > 1; @endphp
<option value="">Choose a member</option>
@foreach($people as $person)<option value="{{ $person->id }}" @selected((int) old($field ?? 'member_id') === $person->id)>{{ $person->name }}{{ $several ? ' ('.$person->group->name.')' : '' }}</option>@endforeach
