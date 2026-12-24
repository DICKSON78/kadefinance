@php
    $regions = \App\Models\Region::orderBy('name')->get();
    $branches = \App\Models\Branch::where('is_active', true)->get();
    $sectors = \App\Models\Sector::orderBy('name')->get();
@endphp

<!-- Section 1: Personal Information -->
<div class="p-6">
    <div class="flex items-center mb-6">
        <div class="h-10 w-10 rounded-lg flex items-center justify-center mr-3 flex-shrink-0" style="background: rgba(47,93,91,0.08);">
            <i class="ph ph-identification-card" style="color:#2F5D5B;"></i>
        </div>
        <div>
            <h3 class="text-lg font-bold text-gray-900">Personal Information</h3>
            <p class="text-sm text-gray-600">Basic personal and demographic details</p>
        </div>
    </div>
    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
        <x-field label="First Name" name="first_name" required>
            <x-form.input icon="ph-user" type="text" name="first_name" value="{{ old('first_name', $client->first_name) }}" placeholder="e.g. John" required />
        </x-field>
        <x-field label="Middle Name" name="middle_name">
            <x-form.input icon="ph-user" type="text" name="middle_name" value="{{ old('middle_name', $client->middle_name) }}" placeholder="e.g. Joseph" />
        </x-field>
        <x-field label="Last Name" name="last_name" required>
            <x-form.input icon="ph-user" type="text" name="last_name" value="{{ old('last_name', $client->last_name) }}" placeholder="e.g. Doe" required />
        </x-field>
        <x-field label="Gender" name="gender" required>
            <x-form.select icon="ph-gender-intersex" name="gender" required>
                <option value="Male" {{ old('gender', $client->gender) === 'Male' ? 'selected' : '' }}>Male</option>
                <option value="Female" {{ old('gender', $client->gender) === 'Female' ? 'selected' : '' }}>Female</option>
            </x-form.select>
        </x-field>
        <x-field label="Date of Birth" name="date_of_birth">
            <x-form.input icon="ph-calendar-dots" type="date" name="date_of_birth" value="{{ old('date_of_birth', $client->date_of_birth?->format('Y-m-d')) }}" />
        </x-field>
        <x-field label="Occupation" name="occupation">
            <x-form.input icon="ph-briefcase" type="text" name="occupation" value="{{ old('occupation', $client->occupation) }}" placeholder="e.g. Businessperson" />
        </x-field>
        <x-field label="Employer" name="employer">
            <x-form.input icon="ph-buildings" type="text" name="employer" value="{{ old('employer', $client->employer) }}" placeholder="e.g. ABC Enterprises" />
        </x-field>
        <x-field label="Sector" name="sector_id">
            <x-form.select icon="ph-tag" name="sector_id">
                <option value="">—</option>
                @foreach($sectors as $sector)
                    <option value="{{ $sector->id }}" {{ old('sector_id', $client->sector_id) == $sector->id ? 'selected' : '' }}>{{ $sector->name }}</option>
                @endforeach
            </x-form.select>
        </x-field>
        <x-field label="Address (Street/Road)" name="address">
            <x-form.input icon="ph-map-pin" type="text" name="address" value="{{ old('address', $client->address) }}" placeholder="e.g. Mtaa, Area, Plot No." />
        </x-field>
        <x-field label="Region" name="region_id">
            <x-form.select icon="ph-globe" name="region_id" id="region_id">
                <option value="">—</option>
                @foreach($regions as $region)
                    <option value="{{ $region->id }}" {{ old('region_id', $client->region_id) == $region->id ? 'selected' : '' }}>{{ $region->name }}</option>
                @endforeach
            </x-form.select>
        </x-field>
        <x-field label="District" name="district_id">
            <x-form.select icon="ph-map-pin" name="district_id" id="district_id">
                <option value="">—</option>
            </x-form.select>
        </x-field>
    </div>
</div>

<!-- Section 2: Contact & Identification -->
<div class="p-6 bg-gray-50">
    <div class="flex items-center mb-6">
        <div class="h-10 w-10 rounded-lg flex items-center justify-center mr-3 flex-shrink-0" style="background: rgba(47,93,91,0.08);">
            <i class="ph ph-phone" style="color:#2F5D5B;"></i>
        </div>
        <div>
            <h3 class="text-lg font-bold text-gray-900">Contact & Identification</h3>
            <p class="text-sm text-gray-600">Phone, email and identity documents</p>
        </div>
    </div>
    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
        <x-field label="Phone Number" name="phone" required>
            <x-form.input icon="ph-phone" type="text" name="phone" value="{{ old('phone', $client->phone) }}" placeholder="+255 7XX XXX XXX" required />
        </x-field>
        <x-field label="Second Phone" name="phone2">
            <x-form.input icon="ph-phone" type="text" name="phone2" value="{{ old('phone2', $client->phone2) }}" placeholder="+255 7XX XXX XXX" />
        </x-field>
        <x-field label="Email" name="email">
            <x-form.input icon="ph-envelope-simple" type="email" name="email" value="{{ old('email', $client->email) }}" placeholder="john@example.com" />
        </x-field>
        <x-field label="Identification Type" name="id_type">
            <x-form.select icon="ph-identification-card" name="id_type">
                <option value="">—</option>
                @foreach(['NIDA' => 'NIDA', 'TIN' => 'TIN', 'Passport' => 'Passport', 'Driving License' => 'Driving License', 'Voters ID' => 'Voters ID', 'Pension Card' => 'Pension Card'] as $val => $lbl)
                    <option value="{{ $val }}" {{ old('id_type', $client->id_type) === $val ? 'selected' : '' }}>{{ $lbl }}</option>
                @endforeach
            </x-form.select>
        </x-field>
        <x-field label="ID Number" name="id_number">
            <x-form.input icon="ph-identification-card" type="text" name="id_number" value="{{ old('id_number', $client->id_number) }}" placeholder="e.g. 19870101-12345-12345" />
        </x-field>
        <x-field label="Branch" name="branch_id">
            <x-form.select icon="ph-buildings" name="branch_id">
                <option value="">—</option>
                @foreach($branches as $branch)
                    <option value="{{ $branch->id }}" {{ old('branch_id', $client->branch_id) == $branch->id ? 'selected' : '' }}>{{ $branch->name }}</option>
                @endforeach
            </x-form.select>
        </x-field>
        <div class="md:col-span-2">
            <x-field label="Status" name="is_active">
                <label class="inline-flex items-center gap-2 mt-1 cursor-pointer flex items-center gap-3">
                    <span class="flex items-center justify-center h-10 w-10 rounded-lg flex-shrink-0" style="background: rgba(47,93,91,0.08);"><i class="ph ph-toggle-right" style="color:#2F5D5B;"></i></span>
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" class="rounded border-gray-300" style="accent-color:#2F5D5B" {{ old('is_active', $client->is_active ?? true) ? 'checked' : '' }}>
                    <span class="text-sm text-gray-600">Active client (allowed to apply for loans and open accounts)</span>
                </label>
            </x-field>
        </div>
    </div>
</div>

<!-- Section 3: Financial Assessment (BOT Reg 38) -->
<div class="p-6 bg-white border-t border-gray-200">
    <div class="flex items-center mb-6">
        <div class="h-10 w-10 rounded-lg flex items-center justify-center mr-3 flex-shrink-0" style="background: rgba(47,93,91,0.08);">
            <i class="ph ph-vault" style="color:#2F5D5B;"></i>
        </div>
        <div>
            <h3 class="text-lg font-bold text-gray-900">Financial Assessment</h3>
            <p class="text-sm text-gray-600">BOT Regulation 38 client capacity & source of repayment</p>
        </div>
    </div>
    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
        <x-field label="Marital Status" name="marital_status">
            <x-form.select icon="ph-heart" name="marital_status">
                <option value="">—</option>
                @foreach(['Single','Married','Divorced','Widowed','Separated'] as $ms)
                    <option value="{{ $ms }}" {{ old('marital_status', $client->marital_status) === $ms ? 'selected' : '' }}>{{ $ms }}</option>
                @endforeach
            </x-form.select>
        </x-field>
        <x-field label="Number of Dependents" name="dependents">
            <x-form.input icon="ph-users-three" type="number" name="dependents" value="{{ old('dependents', $client->dependents) }}" min="0" placeholder="e.g. 3" />
        </x-field>
        <x-field label="Monthly Income (TZS)" name="monthly_income">
            <x-form.input icon="ph-coins" type="number" name="monthly_income" value="{{ old('monthly_income', $client->monthly_income) }}" min="0" step="0.01" placeholder="e.g. 1,500,000" />
        </x-field>
        <x-field label="Monthly Expenses (TZS)" name="monthly_expenses">
            <x-form.input icon="ph-receipt" type="number" name="monthly_expenses" value="{{ old('monthly_expenses', $client->monthly_expenses) }}" min="0" step="0.01" placeholder="e.g. 900,000" />
        </x-field>
        <x-field label="Estimated Assets (TZS)" name="estimated_assets">
            <x-form.input icon="ph-warehouse" type="number" name="estimated_assets" value="{{ old('estimated_assets', $client->estimated_assets) }}" min="0" step="0.01" placeholder="e.g. 8,000,000" />
        </x-field>
        <div class="md:col-span-2">
            <x-field label="Other Existing Loans" name="other_loan_details">
                <x-form.input icon="ph-list-bullets" type="text" name="other_loan_details" value="{{ old('other_loan_details', $client->other_loan_details) }}" placeholder="e.g. NMB loan TZS 2,000,000 @ 18%" />
            </x-field>
        </div>
        <div class="md:col-span-2">
            <div class="rounded-lg p-4" style="background:#F3F8F7; border:1px solid #B5D0CD;">
                <label class="inline-flex items-start gap-3 cursor-pointer">
                    <span class="flex items-center justify-center h-10 w-10 rounded-lg flex-shrink-0" style="background: rgba(47,93,91,0.08);"><i class="ph ph-eye" style="color:#2F5D5B;"></i></span>
                    <span>
                        <span class="text-sm font-semibold" style="color:#2F5D5B;">Politically Exposed Person (PEP)</span>
                        <span class="text-sm text-gray-600 block">Disclose if the client (or close associate) holds / has held a prominent public position. PEP clients require enhanced due diligence (AML/CFT Regs).</span>
                        <input type="hidden" name="is_pep" value="0">
                        <input type="checkbox" name="is_pep" value="1" class="mt-2 rounded border-gray-300" style="accent-color:#2F5D5B" {{ old('is_pep', $client->is_pep) ? 'checked' : '' }}>
                    </span>
                </label>
            </div>
        </div>
    </div>
</div>

<!-- Section 4: Consent Declaration -->
<div class="p-6 bg-gray-50 border-t">
    <div class="flex items-center mb-6">
        <div class="h-10 w-10 rounded-lg flex items-center justify-center mr-3 flex-shrink-0" style="background: rgba(47,93,91,0.08);">
            <i class="ph ph-signature" style="color:#2F5D5B;"></i>
        </div>
        <div>
            <h3 class="text-lg font-bold text-gray-900">Consent & Information Sharing</h3>
            <p class="text-sm text-gray-600">Client consent to share data with CRB / regulators (BOT Reg 38(3))</p>
        </div>
    </div>
    <label class="inline-flex items-start gap-3 cursor-pointer">
        <span class="flex items-center justify-center h-8 w-8 rounded-lg flex-shrink-0" style="background: rgba(47,93,91,0.08);"><i class="ph ph-checks" style="color:#2F5D5B;"></i></span>
        <span>
            <input type="hidden" name="consent_shared" value="0">
            <input type="checkbox" name="consent_shared" value="1" class="mt-1 rounded border-gray-300" style="accent-color:#2F5D5B"
                   {{ old('consent_shared', $client->consent_shared) ? 'checked' : '' }}
                   onchange="document.getElementById('consent_date').value = this.checked ? '{{ now()->toDateString() }}' : '';">
            <span class="text-sm font-semibold text-gray-800">I consent to the sharing of my credit information with credit reference bureaus and regulatory authorities as required by law.</span>
            <span class="text-sm text-gray-600 block mt-1">This declaration satisfies the BOT Regulation 38(3) requirement for client consent before credit information is reported to a CRB.</span>
        </span>
    </label>
    <div class="mt-4 max-w-sm">
        <x-form.input icon="ph-calendar-dots" type="date" name="consent_date" id="consent_date" value="{{ old('consent_date', $client->consent_date?->format('Y-m-d')) }}" />
    </div>
</div>

@push('scripts')
<script>
    const districtsByRegion = @json(\App\Models\District::select('id', 'name', 'region_id')->get()->groupBy('region_id'));
    const selectedDistrict = {{ $client->district_id ?? 0 }};

    function populateDistricts() {
        const regionId = document.getElementById('region_id').value;
        const select = document.getElementById('district_id');
        select.innerHTML = '<option value="">—</option>';
        const districts = (districtsByRegion[regionId] || []);
        for (const d of districts) {
            const opt = document.createElement('option');
            opt.value = d.id;
            opt.textContent = d.name;
            if (d.id == selectedDistrict) opt.selected = true;
            select.appendChild(opt);
        }
    }
    document.getElementById('region_id').addEventListener('change', populateDistricts);
    populateDistricts();
</script>
@endpush