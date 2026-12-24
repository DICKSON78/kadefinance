@php
    $branches = \App\Models\Branch::where('is_active', true)->get();
    $centers = \App\Models\Center::where('is_active', true)->get();
@endphp

<!-- Section 1: Group Information -->
<div class="p-6">
    <div class="flex items-center mb-6">
        <div class="h-10 w-10 rounded-lg flex items-center justify-center mr-3 flex-shrink-0" style="background: #F4F5FB;">
            <i class="ph ph-selection-all" style="color:#4E5186;"></i>
        </div>
        <div>
            <h3 class="text-lg font-bold text-gray-900">Group Information</h3>
            <p class="text-sm text-gray-600">Name, code and assignment details</p>
        </div>
    </div>
    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
        <x-field label="Group Name" name="name" required>
            <x-form.input icon="ph-users-three" type="text" name="name" value="{{ old('name', $group->name) }}" placeholder="e.g. Village Savings Group" required />
        </x-field>
        <x-field label="Number / Code" name="code">
            <x-form.input icon="ph-hash" type="text" name="code" value="{{ old('code', $group->code) }}" placeholder="GRP-0001" />
        </x-field>
        <x-field label="Branch" name="branch_id">
            <x-form.select icon="ph-buildings" name="branch_id">
                <option value="">—</option>
                @foreach($branches as $branch)
                    <option value="{{ $branch->id }}" {{ old('branch_id', $group->branch_id) == $branch->id ? 'selected' : '' }}>{{ $branch->name }}</option>
                @endforeach
            </x-form.select>
        </x-field>
        <x-field label="Center" name="center_id">
            <x-form.select icon="ph-map-pin" name="center_id">
                <option value="">—</option>
                @foreach($centers as $center)
                    <option value="{{ $center->id }}" {{ old('center_id', $group->center_id) == $center->id ? 'selected' : '' }}>{{ $center->name }}</option>
                @endforeach
            </x-form.select>
        </x-field>
        @if($group->exists)
            <x-field label="Status" name="is_active">
                <x-form.select id="is_active" name="is_active">
                    <option value="1" @selected(old('is_active', (int) $group->is_active) == 1)>Active</option>
                    <option value="0" @selected(old('is_active', (int) $group->is_active) == 0)>Inactive</option>
                </x-form.select>
            </x-field>
        @endif
        <div class="md:col-span-2">
            <x-field label="Description" name="description">
                <x-form.textarea icon="ph-text-align-left" name="description" rows="2">{{ old('description', $group->description) }}</x-form.textarea>
            </x-field>
        </div>
    </div>
</div>

<!-- Section 2: Members -->
<div class="p-6 bg-gray-50">
    <div class="flex items-center mb-6">
        <div class="h-10 w-10 rounded-lg flex items-center justify-center mr-3 flex-shrink-0" style="background: #F4F5FB;">
            <i class="ph ph-user-plus" style="color:#4E5186;"></i>
        </div>
        <div>
            <h3 class="text-lg font-bold text-gray-900">Members</h3>
            <p class="text-sm text-gray-600">Select the clients that belong to this group</p>
        </div>
    </div>
    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-3">
        @foreach($clients as $client)
        <label class="flex items-center gap-3 p-3 rounded-xl border border-gray-200 cursor-pointer hover:border-[#6E72A8] hover:bg-[#F5F5FB] transition-colors">
            <input type="checkbox" name="member_ids[]" value="{{ $client->id }}"
                   class="rounded border-gray-300" style="accent-color:#4E5186"
                   @if(is_array(old('member_ids', $selectedMemberIds ?? [])) && in_array($client->id, old('member_ids', $selectedMemberIds ?? []))) checked @elseif(isset($groupMembers) && in_array($client->id, $groupMembers)) checked @endif>
            <div>
                <p class="text-sm font-semibold text-gray-900">{{ $client->full_name }}</p>
                <p class="text-xs text-gray-400">{{ $client->client_no }}</p>
            </div>
        </label>
        @endforeach
    </div>
</div>
