{{-- Own forms of the institution on this record. --}}
<div class="space-y-6">
@foreach($forms as $form)
    @php $rows = $form->rows; $new = 'fill'.$form->id.'new'; $only = $form->many ? null : $rows->first(); @endphp
    <section class="card p-5">
        <div class="flex items-center justify-between gap-3 mb-4"><h2 class="font-semibold">{{ $form->name }}@if($form->needed_at && $rows->isEmpty()) <span class="badge badge-amber ml-1">Needed</span>@endif</h2>
            @if($canFill)<button type="button" class="kade-btn kade-btn-outline kade-btn-sm" onclick="openModal('{{ $only ? 'fill'.$form->id.'r'.$only->id : $new }}')"><i class="ph ph-{{ $only ? 'pencil-simple' : 'plus' }}"></i> {{ $only ? 'Edit' : ($form->many ? 'Add' : 'Fill in') }}</button>@endif</div>
        @if($rows->isEmpty())<p class="text-sm text-gray-600">Not filled in yet.</p>
        @elseif($only)<dl class="grid sm:grid-cols-2 gap-x-6 gap-y-3 text-sm">@foreach($form->fields as $field)<div><dt class="text-gray-600">{{ $field->label }}</dt><dd class="font-medium break-words">{{ $field->shown($only->data) ?: '—' }}</dd></div>@endforeach</dl>
        @else<div class="overflow-x-auto"><table class="kade-table"><thead><tr>@foreach($form->fields as $field)<th @class(['text-right' => $field->type === 'number'])>{{ $field->label }}</th>@endforeach<th></th></tr></thead><tbody>
            @foreach($rows as $row)<tr>@foreach($form->fields as $field)<td @class(['text-right tabular-nums' => $field->type === 'number'])>{{ $field->shown($row->data) ?: '—' }}</td>@endforeach
                <td>@if($canFill)<div class="flex justify-end gap-2"><button type="button" class="kade-btn kade-btn-outline kade-btn-xs" onclick="openModal('fill{{ $form->id }}r{{ $row->id }}')">Edit</button><form method="POST" action="{{ route('fields.rows.destroy', $row) }}" data-confirm="Remove this row?">@csrf @method('DELETE')<button class="kade-btn kade-btn-outline kade-btn-xs">Remove</button></form></div>@endif</td></tr>@endforeach
        </tbody></table></div>@endif
    </section>
    @if($canFill)
        @foreach($rows->when(! $form->many, fn ($rows) => $rows->take(1))->push(null) as $row)
            @php $modal = $row ? 'fill'.$form->id.'r'.$row->id : $new; @endphp
            <x-modal :id="$modal" icon="ph-textbox" :title="$form->name"><form method="POST" action="{{ route('fields.fill', [$form, $record->getKey()]) }}" class="space-y-4">@csrf @if($row)<input type="hidden" name="row" value="{{ $row->id }}">@endif
                @foreach($form->fields as $field)
                    @php $id = $modal.$field->key(); $name = 'data['.$field->key().']'; $value = $row?->data[$field->key()] ?? null; $must = $field->is_required && $field->type !== 'yes'; @endphp
                    @if($field->type === 'yes')<label class="flex items-center gap-3 text-sm"><input type="checkbox" name="{{ $name }}" value="1" @checked($value)> {{ $field->label }}</label>
                    @else<x-field :label="$field->label" :name="$id" :required="$must">
                        @if($field->type === 'long')<textarea id="{{ $id }}" name="{{ $name }}" rows="3" maxlength="2000" class="kade-input" @required($must)>{{ $value }}</textarea>
                        @elseif($field->type === 'choice')<select id="{{ $id }}" name="{{ $name }}" class="kade-input" @required($must)><option value="">Choose</option>@foreach($field->choices ?? [] as $choice)<option @selected($choice === $value)>{{ $choice }}</option>@endforeach</select>
                        @else<input id="{{ $id }}" name="{{ $name }}" type="{{ ['number' => 'number', 'date' => 'date'][$field->type] ?? 'text' }}" @if($field->type === 'number') step="any" @endif value="{{ $value }}" maxlength="255" class="kade-input" @required($must)>@endif
                    </x-field>@endif
                @endforeach
                @include('insurer._buttons', ['modal' => $modal, 'label' => 'Save'])</form></x-modal>
        @endforeach
    @endif
@endforeach
</div>
