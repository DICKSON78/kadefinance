@php $on ??= null; $field ??= null; @endphp
<x-modal id="newTask" size="lg" icon="ph-check-square" title="New task" :subtitle="$on?->full_name"><form method="POST" action="{{ route('crm.tasks.store') }}" class="space-y-4">@csrf @if($on)<input type="hidden" name="{{ $field }}" value="{{ $on->id }}">@endif
    <x-field label="What to do" name="title" required><x-form.input id="title" name="title" maxlength="255" value="{{ old('title') }}" placeholder="Call about the papers" required /></x-field>
    <div class="grid sm:grid-cols-2 gap-4">
        <x-field label="Kind" name="task_kind" required><x-form.select id="task_kind" name="kind">@foreach(array_keys(\App\Models\CrmTask::KINDS) as $kind)<option @selected(old('kind') === $kind)>{{ $kind }}</option>@endforeach</x-form.select></x-field>
        <x-field label="Who" name="task_who"><x-form.select id="task_who" name="assigned_to">@foreach($officers as $one)<option value="{{ $one->id }}" @selected(old('assigned_to', auth()->id()) == $one->id)>{{ $one->name }}</option>@endforeach</x-form.select></x-field>
        <x-field label="Day" name="due_on" required><x-form.input type="date" id="due_on" name="due_on" min="{{ today()->toDateString() }}" value="{{ old('due_on', today()->toDateString()) }}" required /></x-field>
        <x-field label="Time" name="due_at"><x-form.input type="time" id="due_at" name="due_at" value="{{ old('due_at') }}" /></x-field></div>
    @if(! $on && isset($clients))<x-field label="Client" name="task_client"><x-form.select id="task_client" name="client_id"><option value="">None</option>@foreach($clients as $client)<option value="{{ $client->id }}">{{ $client->full_name }}, {{ $client->client_no }}</option>@endforeach</x-form.select></x-field>@endif
    <x-field label="Note" name="task_note"><x-form.textarea id="task_note" name="note" rows="2" maxlength="2000">{{ old('note') }}</x-form.textarea></x-field>
    @include('insurer._buttons', ['modal' => 'newTask', 'label' => 'Save'])</form></x-modal>
