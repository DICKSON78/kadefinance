@php
    $days = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];
@endphp

<div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
    <div>
        <label class="form-label">Center Code <span class="text-red-500">*</span></label>
        <x-form.input type="text" name="code" value="{{ old('code', $center->code) }}" placeholder="e.g. CTR-001" required />
    </div>
    <div>
        <label class="form-label">Center Name <span class="text-red-500">*</span></label>
        <x-form.input type="text" name="name" value="{{ old('name', $center->name) }}" placeholder="e.g. Mwananyamala Center A" required />
    </div>
</div>

<div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-4">
    <div>
        <label class="form-label">Meeting Frequency</label>
        <x-form.select name="meeting_frequency">
            @foreach(['Weekly' => 'Weekly', 'Biweekly' => 'Biweekly', 'Monthly' => 'Monthly'] as $val => $lbl)
                <option value="{{ $val }}" {{ old('meeting_frequency', $center->meeting_frequency ?: 'Weekly') == $val ? 'selected' : '' }}>{{ $lbl }}</option>
            @endforeach
        </x-form.select>
    </div>
    <div>
        <label class="form-label">Meeting Day</label>
        <x-form.select name="meeting_day">
            <option value="">Select day</option>
            @foreach($days as $val => $lbl)
                <option value="{{ $val }}" {{ old('meeting_day', $center->meeting_day) == $val ? 'selected' : '' }}>{{ $lbl }}</option>
            @endforeach
        </x-form.select>
    </div>
    <div>
        <label class="form-label">Meeting Time</label>
        <x-form.input type="time" name="meeting_time" value="{{ old('meeting_time', $center->meeting_time ? \Carbon\Carbon::parse($center->meeting_time)->format('H:i') : '') }}" />
    </div>
</div>

<div class="mb-4">
    <label class="form-label">Address</label>
    <x-form.textarea name="address" rows="2" placeholder="Physical address">{{ old('address', $center->address) }}</x-form.textarea>
</div>

<div class="mb-4">
    <label class="form-label">Status</label>
    <x-form.select name="is_active">
        <option value="1" {{ old('is_active', $center->is_active ? '1' : '0') == '1' ? 'selected' : '' }}>Active</option>
        <option value="0" {{ old('is_active', $center->is_active ? '1' : '0') == '0' ? 'selected' : '' }}>Inactive</option>
    </x-form.select>
</div>