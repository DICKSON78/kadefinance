@extends('layouts.app')

@section('title', 'Branches - KADEFinance')

@section('content')
<div class="page-header">
    <div class="page-header-left">
        <div class="page-header-icon">
            <i class="ph ph-buildings"></i>
        </div>
        <div>
            <h1>Branches</h1>
            <p class="subtitle">Office branches and their contact details</p>
        </div>
    </div>
    <button type="button" class="kade-btn kade-btn-primary" onclick="openBranchModal()">
        <i class="ph ph-plus"></i>
        <span>Add Branch</span>
    </button>
</div>

<div class="card">
    <div class="overflow-x-auto">
        <table class="kade-table">
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Code</th>
                    <th>Short Name</th>
                    <th>Region</th>
                    <th>Phone</th>
                    <th>Email</th>
                    <th>Institution</th>
                    <th>Status</th>
                    <th class="text-right">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($branches as $branch)
                <tr>
                    <td class="font-semibold text-gray-900">{{ $branch->name }}</td>
                    <td class="text-gray-500">{{ $branch->code }}</td>
                    <td class="text-gray-500">{{ $branch->short_name ?? '—' }}</td>
                    <td class="text-gray-500">{{ $branch->region?->name ?? '—' }}</td>
                    <td class="text-gray-500">{{ $branch->phone ?? '—' }}</td>
                    <td class="text-gray-500">{{ $branch->email ?? '—' }}</td>
                    <td class="text-gray-500">{{ $branch->institution?->name ?? '—' }}</td>
                    <td>
                        <span class="badge badge-{{ $branch->is_active ? 'green' : 'gray' }}">{{ $branch->is_active ? 'Active' : 'Inactive' }}</span>
                    </td>
                    <td>
                        <div class="flex items-center justify-end gap-2">
                            <button type="button" class="kade-btn kade-btn-outline kade-btn-sm"
                                onclick='editBranch({{ json_encode($branch->only(['id','name','code','short_name','address','phone','email','institution_id','region_id','is_active'])) }})'>
                                <i class="ph ph-pencil-simple-line"></i>
                            </button>
                            <form method="POST" action="{{ route('admin.branches.toggle', $branch) }}" data-confirm="Toggle status for {{ $branch->name }}?">
                                @csrf
                                <button type="submit" class="kade-btn kade-btn-outline kade-btn-sm">
                                    <i class="ph {{ $branch->is_active ? 'ph-prohibit' : 'ph-check' }}"></i>
                                </button>
                            </form>
                        </div>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="9" class="text-center py-12">
                        <i class="ph ph-buildings text-4xl text-gray-300 block mb-3"></i>
                        <p class="text-gray-400">No branches yet. Click <strong>Add Branch</strong> to create one.</p>
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<!-- Add/Edit Branch Modal -->
<div class="hidden fixed inset-0 z-50 items-center justify-center p-4" id="branchModal">
    <div class="fixed inset-0 bg-black/50"></div>
    <div class="relative bg-white rounded-xl shadow-2xl w-full max-w-lg">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <h3 class="text-lg font-semibold text-gray-900"><i class="ph ph-buildings mr-2" style="color:#2F5D5B;"></i>Branch</h3>
            <button type="button" onclick="closeBranchModal()" class="text-gray-400 hover:text-gray-600">
                <i class="ph ph-x"></i>
            </button>
        </div>
        <form id="branchForm" method="POST" action="{{ route('admin.branches.store') }}" class="p-6 space-y-4">
            @csrf
            <input type="hidden" name="id" value="">
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="form-label">Branch Name <span class="text-red-500">*</span></label>
                    <x-form.input type="text" name="name" required placeholder="e.g., Dar es Salaam" />
                </div>
                <div>
                    <label class="form-label">Code <span class="text-red-500">*</span></label>
                    <x-form.input type="text" name="code" required placeholder="BR-001" />
                </div>
            </div>
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="form-label">Short Name</label>
                    <x-form.input type="text" name="short_name" placeholder="DAR" />
                </div>
                <div>
                    <label class="form-label">Phone</label>
                    <x-form.input type="text" name="phone" placeholder="+255 XXX XXX XXX" />
                </div>
            </div>
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="form-label">Email</label>
                    <x-form.input type="email" name="email" placeholder="branch@example.com" />
                </div>
                <div>
                    <label class="form-label">Region</label>
                    <x-form.select name="region_id">
                        <option value="">Not recorded</option>
                        @foreach($regions as $region)
                            <option value="{{ $region->id }}">{{ $region->name }}</option>
                        @endforeach
                    </x-form.select>
                </div>
            </div>
            <div>
                <label class="form-label">Address</label>
                <x-form.textarea name="address" rows="2" placeholder="Physical address"></x-form.textarea>
            </div>
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="form-label">Institution <span class="text-red-500">*</span></label>
                    <x-form.select name="institution_id" required>
                        <option value="">Select institution</option>
                        @foreach($institutions as $inst)
                            <option value="{{ $inst->id }}">{{ $inst->name }}</option>
                        @endforeach
                    </x-form.select>
                </div>
                <div>
                    <label class="form-label">Status</label>
                    <x-form.select name="is_active">
                        <option value="1">Active</option>
                        <option value="0">Inactive</option>
                    </x-form.select>
                </div>
            </div>
            <div class="flex items-center justify-end gap-3 pt-4 border-t border-gray-100">
                <button type="button" class="kade-btn kade-btn-outline" onclick="closeBranchModal()">Cancel</button>
                <button type="submit" class="kade-btn kade-btn-primary"><i class="ph ph-floppy-disk"></i> Save Branch</button>
            </div>
        </form>
    </div>
</div>

<script>
    function openBranchModal() {
        document.getElementById('branchForm').reset();
        document.getElementById('branchForm').querySelector('input[name="id"]').value = '';
        document.getElementById('branchModal').classList.remove('hidden');
        document.getElementById('branchModal').classList.add('flex');
    }

    function closeBranchModal() {
        document.getElementById('branchModal').classList.add('hidden');
        document.getElementById('branchModal').classList.remove('flex');
    }

    function editBranch(data) {
        openBranchModal();
        const form = document.getElementById('branchForm');
        const fields = ['id', 'name', 'code', 'short_name', 'address', 'phone', 'email', 'institution_id', 'region_id', 'is_active'];
        fields.forEach(f => {
            const el = form.querySelector(`[name="${f}"]`);
            if (el) el.value = data[f] ?? '';
        });
    }
</script>
@endsection