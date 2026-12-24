@extends('layouts.app')

@section('title', 'Guarantors - KADEFinance')

@section('content')
<x-page-head icon="ph-handshake" title="Guarantors" subtitle="Loan guarantors and their information">
    <x-slot:actions>
        <button onclick="openModal('addGuarantorModal')" class="kade-btn kade-btn-primary">
            <i class="ph ph-user-plus"></i>
            <span>Add Guarantor</span>
        </button>
    </x-slot:actions>
</x-page-head>

@if($errors->any())
    <div class="filter-bar mb-6" style="background:#fef2f2; border-color:#fecaca;">
        <div class="flex items-start gap-3">
            <i class="ph ph-warning mt-0.5" style="color:#dc2626;"></i>
            <div>
                <p class="text-sm font-semibold" style="color:#b91c1c;">Please fix the following errors:</p>
                <ul class="list-disc ml-6 text-sm" style="color:#b91c1c;">
                    @foreach($errors->all() as $error) <li>{{ $error }}</li> @endforeach
                </ul>
            </div>
        </div>
    </div>
@endif

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <!-- Add guarantor -->
    <div class="lg:col-span-1 h-fit">
        <x-section icon="ph-user-plus" title="Add Guarantor" subtitle="Register a loan guarantor">
            @can('clients.manage')
            <form action="{{ route('clients.guarantors.store') }}" method="POST" class="space-y-4">
                @csrf
                <div class="grid grid-cols-2 gap-3">
                    <x-field label="First Name" name="first_name" required>
                        <x-form.input type="text" name="first_name" required value="{{ old('first_name') }}" />
                    </x-field>
                    <x-field label="Last Name" name="last_name" required>
                        <x-form.input type="text" name="last_name" required value="{{ old('last_name') }}" />
                    </x-field>
                </div>
                <x-field label="Middle Name" name="middle_name">
                    <x-form.input type="text" name="middle_name" value="{{ old('middle_name') }}" />
                </x-field>
                <x-field label="Phone" name="phone" required>
                    <x-form.input type="text" name="phone" required value="{{ old('phone') }}" />
                </x-field>
                <x-field label="Email" name="email">
                    <x-form.input type="email" name="email" value="{{ old('email') }}" />
                </x-field>
                <x-field label="Address" name="address">
                    <x-form.input type="text" name="address" value="{{ old('address') }}" />
                </x-field>
                <div class="grid grid-cols-2 gap-3">
                    <x-field label="Identification Type" name="id_type">
                        <x-form.select name="id_type">
                            <option value="">—</option>
                            @foreach(['NIDA' => 'NIDA', 'TIN' => 'TIN', 'Passport' => 'Passport', 'Driving License' => 'Driving License'] as $val => $lbl)
                                <option value="{{ $val }}" {{ old('id_type') === $val ? 'selected' : '' }}>{{ $lbl }}</option>
                            @endforeach
                        </x-form.select>
                    </x-field>
                    <x-field label="Number" name="id_number">
                        <x-form.input type="text" name="id_number" value="{{ old('id_number') }}" />
                    </x-field>
                </div>
                <button type="submit" class="kade-btn kade-btn-primary w-full justify-center">
                    <i class="ph ph-floppy-disk"></i>
                    <span>Save Guarantor</span>
                </button>
            </form>
            @endcan
        </x-section>
    </div>

    <!-- List -->
    <div class="lg:col-span-2 space-y-6">
        <!-- Filters -->
        <div class="filter-bar">
            <form method="GET" class="flex flex-wrap items-end gap-4">
                <div class="flex-1 min-w-[200px]">
                    <label class="form-label">Search</label>
                    <x-form.input icon="ph-magnifying-glass" type="text" name="search" value="{{ request('search') }}" placeholder="Name, phone, ID..." />
                </div>
                <button type="submit" class="kade-btn kade-btn-gold">
                    <i class="ph ph-magnifying-glass"></i> Filter
                </button>
                @if(request()->has('search'))
                    <a href="{{ route('clients.guarantors') }}" class="kade-btn kade-btn-outline">
                        <i class="ph ph-x"></i> Reset
                    </a>
                @endif
            </form>
        </div>

        <x-data-card title="Guarantors" :count="$guarantors->total()">
            <table class="kade-table">
                <thead>
                    <tr>
                        <th>Guarantor</th>
                        <th>Phone</th>
                        <th>ID</th>
                        <th>Status</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($guarantors as $guarantor)
                    <tr>
                        <td>
                            <div class="cell-client">
                                <x-avatar :name="$guarantor->full_name" tone="gold" />
                                <div>
                                    <strong>{{ $guarantor->full_name }}</strong>
                                    <small>{{ $guarantor->address ?? '—' }}</small>
                                </div>
                            </div>
                        </td>
                        <td>{{ $guarantor->phone }}</td>
                        <td class="text-gray-500">{{ $guarantor->id_type ?? '—' }}<br><span class="text-xs">{{ $guarantor->id_number ?? '' }}</span></td>
                        <td>
                            <span class="badge {{ $guarantor->is_active ? 'badge-green' : 'badge-gray' }}">
                                {{ $guarantor->is_active ? 'Active' : 'Inactive' }}
                            </span>
                        </td>
                        <td class="text-right">
                            <div class="flex items-center justify-end gap-1.5">
                                <button onclick="openModal('guarantorEdit{{ $guarantor->id }}')"
                                   class="kade-icon-btn kade-icon-btn-blue" title="Edit">
                                    <i class="ph ph-pencil-simple"></i>
                                </button>
                                @can('clients.manage')
                                <form action="{{ route('clients.guarantors.destroy', $guarantor) }}" method="POST"
                                      data-confirm="Are you sure?" class="inline">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="kade-icon-btn kade-icon-btn-red" title="Delete">
                                        <i class="ph ph-trash"></i>
                                    </button>
                                </form>
                                @endcan
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="5">
                            <x-empty icon="ph-handshake" title="No guarantors yet" subtitle="Guarantors will appear here once added." />
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>

            <x-slot:footer>
                <div class="px-6 py-4">{{ $guarantors->links() }}</div>
            </x-slot:footer>
        </x-data-card>
    </div>
</div>

<!-- Edit guarantor modals -->
@foreach($guarantors as $guarantor)
<x-modal id="guarantorEdit{{ $guarantor->id }}" icon="ph-user-gear" title="Edit Guarantor" subtitle="{{ $guarantor->full_name }}">
    <form action="{{ route('clients.guarantors.update', $guarantor) }}" method="POST" class="space-y-4">
        @csrf
        @method('PUT')
        <div class="grid grid-cols-2 gap-4">
            <x-field label="First Name" name="first_name" required>
                <x-form.input type="text" name="first_name" value="{{ $guarantor->first_name }}" required />
            </x-field>
            <x-field label="Last Name" name="last_name" required>
                <x-form.input type="text" name="last_name" value="{{ $guarantor->last_name }}" required />
            </x-field>
        </div>
        <x-field label="Phone" name="phone" required>
            <x-form.input type="text" name="phone" value="{{ $guarantor->phone }}" required />
        </x-field>
        <x-field label="ID Number" name="id_number">
            <x-form.input type="text" name="id_number" value="{{ $guarantor->id_number }}" />
        </x-field>
        <x-field label="Status" name="is_active">
            <label class="inline-flex items-center gap-2 text-sm text-gray-600 cursor-pointer">
                <input type="checkbox" name="is_active" value="1" class="rounded" style="accent-color:#2F5D5B" {{ $guarantor->is_active ? 'checked' : '' }}>
                Active guarantor
            </label>
        </x-field>
        <div class="flex items-center justify-end gap-3 pt-2">
            <button type="button" onclick="closeModal('guarantorEdit{{ $guarantor->id }}')" class="kade-btn kade-btn-outline">Cancel</button>
            <button type="submit" class="kade-btn kade-btn-primary">
                <i class="ph ph-floppy-disk"></i> Save
            </button>
        </div>
    </form>
</x-modal>
@endforeach
@endsection