@extends('layouts.app')
@section('title', 'Own fields - FedhaDesk')
@section('content')
<x-page-head title="Own fields" subtitle="Ask what your institution needs to know"><x-slot:actions><button type="button" class="kade-btn kade-btn-primary" onclick="openModal('newForm')"><i class="ph ph-plus"></i> Add form</button></x-slot:actions></x-page-head>
<section class="card mb-6"><div class="overflow-x-auto"><table class="kade-table"><thead><tr><th>Form</th><th>Asked about</th><th>Must be filled in</th><th>Product</th><th class="text-right">Questions</th><th class="text-right">Filled in</th><th></th></tr></thead><tbody>
    @forelse($forms as $form)<tr><td class="font-medium">{{ $form->name }}@unless($form->is_active)<span class="badge badge-gray ml-2">Off</span>@endunless</td><td>{{ \App\Models\ExtraForm::KINDS[$form->kind][0] }}</td><td>{{ \App\Models\ExtraForm::STEPS[$form->needed_at] ?? 'Never' }}</td><td>{{ $form->product?->name ?? 'All' }}</td><td class="text-right tabular-nums">{{ $form->fields->count() }}</td><td class="text-right tabular-nums">{{ number_format($form->rows_count) }}</td>
        <td><div class="flex justify-end gap-2"><button type="button" class="kade-btn kade-btn-outline kade-btn-xs" onclick="openModal('form{{ $form->id }}')">Edit</button>@unless($form->rows_count)<form method="POST" action="{{ route('fields.destroy', $form) }}" data-confirm="Remove this form?">@csrf @method('DELETE')<button class="kade-btn kade-btn-outline kade-btn-xs">Remove</button></form>@endunless</div></td></tr>
    @empty<tr><td colspan="7"><x-empty icon="ph-textbox" title="No own forms" subtitle="Add one for a house visit, a business check, or a list of children." /></td></tr>@endforelse
</tbody></table></div></section>
<section class="card p-5"><h2 class="font-semibold">Client form</h2><p class="text-sm text-gray-600 mb-4">First name, last name, gender and phone are always asked.</p>
    <form method="POST" action="{{ route('fields.client') }}">@csrf
        <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4">@foreach(\App\Support\ClientFields::FIELDS as $field => $label)<div><label class="form-label" for="rule_{{ $field }}">{{ $label }}</label><select id="rule_{{ $field }}" name="fields[{{ $field }}]" class="kade-input">@foreach(\App\Support\ClientFields::CHOICES as $value => $choice)<option value="{{ $value }}" @selected(($rules[$field] ?? 'optional') === $value)>{{ $choice }}</option>@endforeach</select></div>@endforeach</div>
        <div class="flex justify-end mt-5"><button class="kade-btn kade-btn-primary">Save</button></div>
    </form></section>
<x-modal id="newForm" icon="ph-textbox" title="Add form" size="lg"><form method="POST" action="{{ route('fields.store') }}" class="space-y-4">@csrf @include('admin._field_form', ['form' => null]) @include('insurer._buttons', ['modal' => 'newForm', 'label' => 'Save'])</form></x-modal>
@foreach($forms as $form)<x-modal id="form{{ $form->id }}" icon="ph-textbox" title="{{ $form->name }}" size="lg"><form method="POST" action="{{ route('fields.update', $form) }}" class="space-y-4">@csrf @method('PUT') @include('admin._field_form')
    <label class="flex items-center gap-3 text-sm"><input type="checkbox" name="is_active" value="1" @checked($form->is_active)> In use</label>@include('insurer._buttons', ['modal' => 'form'.$form->id, 'label' => 'Save'])</form></x-modal>@endforeach
@endsection
