@extends('layouts.app')

@section('title', 'Institutions - FedhaDesk')

@section('content')
<div class="page-header">
    <div class="page-header-left">
        <div class="page-header-icon">
            <i class="ph ph-bank"></i>
        </div>
        <div>
            <h1>Institutions</h1>
            <p class="subtitle">Microfinance institutions and partner organizations</p>
        </div>
    </div>
    <button type="button" class="kade-btn kade-btn-primary" onclick="openInstModal()">
        <i class="ph ph-plus"></i>
        <span>Add Institution</span>
    </button>
</div>

<div class="card">
    <div class="overflow-x-auto">
        <table class="kade-table">
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Code</th>
                    <th>Phone</th>
                    <th>Email</th>
                    <th>Region</th>
                    <th>Branches</th>
                    <th>Status</th>
                    <th class="text-right">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($institutions as $inst)
                <tr>
                    <td class="font-semibold text-gray-900">
                        <div class="flex items-center gap-2">
                            @if($inst->logo)
                                <img src="{{ $inst->logo }}" alt="{{ $inst->name }}" class="w-8 h-8 rounded object-cover">
                            @else
                                <div class="w-8 h-8 rounded flex items-center justify-center text-white text-xs font-bold" style="background:#4E5186;">
                                    {{ Str::upper(mb_substr($inst->name, 0, 2)) }}
                                </div>
                            @endif
                            {{ $inst->name }}
                        </div>
                    </td>
                    <td class="text-gray-500">{{ $inst->code }}</td>
                    <td class="text-gray-500">{{ $inst->phone ?? '—' }}</td>
                    <td class="text-gray-500">{{ $inst->email ?? '—' }}</td>
                    <td class="text-gray-500">{{ $inst->region?->name ?? '—' }}</td>
                    <td class="text-gray-500">{{ $inst->branches_count }}</td>
                    <td>
                        <span class="badge badge-{{ $inst->is_active ? 'green' : 'gray' }}">{{ $inst->is_active ? 'Active' : 'Inactive' }}</span>
                    </td>
                    <td>
                        <div class="flex items-center justify-end gap-2">
                            <button type="button" class="kade-btn kade-btn-outline kade-btn-sm"
                                onclick='editInst({{ json_encode($inst->only(['id','name','code','address','phone','email','region_id','district_id','logo','is_active'])) }})'>
                                <i class="ph ph-pencil-simple-line"></i>
                            </button>
                            <form method="POST" action="{{ route('admin.institutions.toggle', $inst) }}" data-confirm="Toggle status for {{ $inst->name }}?">
                                @csrf
                                <button type="submit" class="kade-btn kade-btn-outline kade-btn-sm">
                                    <i class="ph {{ $inst->is_active ? 'ph-prohibit' : 'ph-check' }}"></i>
                                </button>
                            </form>
                        </div>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="8" class="text-center py-12">
                        <i class="ph ph-bank text-4xl text-gray-300 block mb-3"></i>
                        <p class="text-gray-400">No institutions yet.</p>
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<!-- Add/Edit Institution Modal -->
<div class="hidden fixed inset-0 z-50 items-center justify-center p-4" id="instModal">
    <div class="fixed inset-0 bg-black/50"></div>
    <div class="relative bg-white rounded-xl shadow-2xl w-full max-w-lg">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <h3 class="text-lg font-semibold text-gray-900"><i class="ph ph-bank mr-2" style="color:#4E5186;"></i>Institution</h3>
            <button type="button" onclick="closeInstModal()" class="text-gray-400 hover:text-gray-600">
                <i class="ph ph-x"></i>
            </button>
        </div>
        <form id="instForm" method="POST" action="{{ route('admin.institutions.store') }}" class="p-6 space-y-4">
            @csrf
            <input type="hidden" name="id" value="">
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="form-label">Institution Name <span class="text-red-500">*</span></label>
                    <x-form.input type="text" name="name" required placeholder="e.g., Umoja Microfinance" />
                </div>
                <div>
                    <label class="form-label">Code <span class="text-red-500">*</span></label>
                    <x-form.input type="text" name="code" required placeholder="UMOJA" />
                </div>
            </div>
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="form-label">Phone</label>
                    <x-form.input type="text" name="phone" placeholder="+255 XXX XXX XXX" />
                </div>
                <div>
                    <label class="form-label">Email</label>
                    <x-form.input type="email" name="email" placeholder="info@example.com" />
                </div>
            </div>
            <div>
                <label class="form-label">Address</label>
                <x-form.textarea name="address" rows="2" placeholder="Physical address"></x-form.textarea>
            </div>
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="form-label">Region</label>
                    <x-form.select name="region_id" id="instRegion">
                        <option value="">Select region</option>
                        @foreach($regions as $region)
                            <option value="{{ $region->id }}">{{ $region->name }}</option>
                        @endforeach
                    </x-form.select>
                </div>
                <div>
                    <label class="form-label">District</label>
                    <x-form.select name="district_id" id="instDistrict">
                        <option value="">Select district</option>
                        @foreach($districts as $d)
                            <option value="{{ $d->id }}" data-region="{{ $d->region_id }}">{{ $d->name }}</option>
                        @endforeach
                    </x-form.select>
                </div>
            </div>
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="form-label">Logo URL</label>
                    <x-form.input type="text" name="logo" placeholder="https://..." />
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
                <button type="button" class="kade-btn kade-btn-outline" onclick="closeInstModal()">Cancel</button>
                <button type="submit" class="kade-btn kade-btn-primary"><i class="ph ph-floppy-disk"></i> Save Institution</button>
            </div>
        </form>
    </div>
</div>

<script>
    const districtOptions = @json($districts->map(fn($d) => ['id' => $d->id, 'name' => $d->name, 'region_id' => $d->region_id]));

    function filterDistricts(regionId, keepValue = '') {
        const sel = document.getElementById('instDistrict');
        const current = keepValue || (sel.value);
        sel.innerHTML = '<option value="">Select district</option>';
        districtOptions.filter(d => String(d.region_id) === String(regionId)).forEach(d => {
            const opt = document.createElement('option');
            opt.value = d.id;
            opt.textContent = d.name;
            sel.appendChild(opt);
        });
        if (keepValue) sel.value = keepValue;
    }

    document.getElementById('instRegion').addEventListener('change', function () {
        filterDistricts(this.value);
    });

    function openInstModal() {
        document.getElementById('instForm').reset();
        document.getElementById('instForm').querySelector('input[name="id"]').value = '';
        filterDistricts('', '');
        document.getElementById('instModal').classList.remove('hidden');
        document.getElementById('instModal').classList.add('flex');
    }

    function closeInstModal() {
        document.getElementById('instModal').classList.add('hidden');
        document.getElementById('instModal').classList.remove('flex');
    }

    function editInst(data) {
        openInstModal();
        const form = document.getElementById('instForm');
        const fields = ['id', 'name', 'code', 'address', 'phone', 'email', 'logo', 'is_active'];
        fields.forEach(f => {
            form.querySelector(`[name="${f}"]`).value = data[f] ?? '';
        });
        if (data.region_id) {
            form.querySelector('[name="region_id"]').value = data.region_id;
            filterDistricts(data.region_id, data.district_id ?? '');
        }
    }
</script>
@endsection