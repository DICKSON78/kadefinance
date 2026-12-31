@extends('layouts.app')

@section('title', 'Guarantors - FedhaDesk')

@section('content')
<x-page-head icon="ph-handshake" title="Guarantors" subtitle="People who stand for the loans of others">
    <x-slot:actions> @can('clients.manage')<button type="button" onclick="openModal('guarantorNew')" class="kade-btn kade-btn-primary"><i class="ph ph-user-plus"></i> Add guarantor</button>@endcan </x-slot:actions>
</x-page-head>

<x-stat-cards :cards="$cards" />

<x-data-card :rows="$guarantors" title="Guarantors" :count="$guarantors->total()">
    <table class="kade-table">
        <thead><tr><th>Guarantor</th><th data-mark="ph-phone">Phone</th><th data-mark="ph-identification-card">ID</th><th data-mark="ph-briefcase">Work</th><th data-mark="ph-hand-coins">Stands for</th><th>Status</th><th class="text-right">Actions</th></tr></thead>
        <tbody>
            @forelse($guarantors as $guarantor)
                <tr>
                    <td><x-person :of="$guarantor" :sub="$guarantor->address ?: ($guarantor->relationship ?: 'No address yet')" /></td>
                    <td class="whitespace-nowrap">{{ $guarantor->phone }}@if($guarantor->email)<span class="block text-xs text-gray-600">{{ $guarantor->email }}</span> @endif</td>
                    <td class="whitespace-nowrap">@if($guarantor->id_number)<span>{{ $guarantor->id_number }}</span><span class="block text-xs text-gray-600">{{ $guarantor->id_type ?: 'Kind not written' }}</span>@else — @endif</td>
                    <td>@if($guarantor->occupation || $guarantor->employer || $guarantor->monthly_income)<span>{{ $guarantor->occupation ?: ($guarantor->employer ?: 'Not written') }}</span><span class="block text-xs text-gray-600">{{ $guarantor->monthly_income ? 'TZS '.number_format($guarantor->monthly_income).' a month' : $guarantor->employer }}</span>@else — @endif</td>
                    <td class="whitespace-nowrap">{{ ($standing[$guarantor->id] ?? 0) ? $standing[$guarantor->id].' '.Str::plural('loan', $standing[$guarantor->id]) : '—' }}</td>
                    <td><span class="badge {{ $guarantor->is_active ? 'badge-green' : 'badge-gray' }}">{{ $guarantor->is_active ? 'Active' : 'Inactive' }}</span></td>
                    <td>
                        <div class="flex items-center justify-end gap-1.5">
                            <button type="button" onclick="openModal('guarantorPapers{{ $guarantor->id }}')" class="kade-icon-btn kade-icon-btn-brand" title="Papers ({{ $guarantor->documents->count() }})" aria-label="Papers of {{ $guarantor->full_name }}"><i class="ph {{ $guarantor->documents->isEmpty() ? 'ph-folder' : 'ph-folder-open' }}"></i></button>
                            @can('clients.manage')
                                <button type="button" onclick="openModal('guarantorEdit{{ $guarantor->id }}')" class="kade-icon-btn kade-icon-btn-blue" title="Edit" aria-label="Edit {{ $guarantor->full_name }}"><i class="ph ph-pencil-simple"></i></button>
                                <form action="{{ route('clients.guarantors.destroy', $guarantor) }}" method="POST" data-confirm="Delete {{ $guarantor->full_name }}?" class="inline">@csrf @method('DELETE')<button type="submit" class="kade-icon-btn kade-icon-btn-red" title="Delete" aria-label="Delete {{ $guarantor->full_name }}"><i class="ph ph-trash"></i></button></form>
                            @endcan
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="7"><x-empty icon="ph-handshake" title="No guarantors here" subtitle="Add one, and they can stand for a loan." /></td></tr>
            @endforelse
        </tbody>
    </table>
</x-data-card>
@if($guarantors->hasPages())<div class="mt-4">{{ $guarantors->links() }}</div>@endif

@can('clients.manage')
    <x-modal id="guarantorNew" icon="ph-user-plus" title="Add guarantor" subtitle="Only the names and the phone are needed now" size="xl">
        @include('clients.guarantors._form', ['guarantor' => null, 'modal' => 'guarantorNew'])
    </x-modal>
@endcan
@foreach($guarantors as $guarantor)
    <x-modal id="guarantorPapers{{ $guarantor->id }}" icon="ph-folder-open" title="Papers" subtitle="{{ $guarantor->full_name }}" size="lg">
        @include('partials._papers', ['kind' => 'guarantor', 'owner' => $guarantor, 'types' => \App\Models\Document::GUARANTOR_TYPES, 'canAdd' => auth()->user()->can('clients.manage'), 'canDelete' => auth()->user()->can('clients.manage')])
    </x-modal>
    @can('clients.manage')
        <x-modal id="guarantorEdit{{ $guarantor->id }}" icon="ph-user-gear" title="Edit guarantor" subtitle="{{ $guarantor->full_name }}" size="xl">
            @include('clients.guarantors._form', ['modal' => 'guarantorEdit'.$guarantor->id])
        </x-modal>
    @endcan
@endforeach
@if($errors->any() && str_starts_with((string) old('_modal'), 'guarantor'))<script>document.getElementById({{ Js::from(old('_modal')) }})?.classList.remove('hidden');</script>@endif
@endsection
