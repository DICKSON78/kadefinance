{{-- The dates and kind of a leave request; $prefix keeps ids apart. --}}
<div class="grid sm:grid-cols-2 gap-4" x-data="{ type: @js(old('leave_type', '')), from: @js(old('leave_from', '')), to: @js(old('leave_to', '')), get days() { const d = (new Date(this.to) - new Date(this.from)) / 864e5 + 1; return d > 0 ? d : 0; } }">
    <div class="sm:col-span-2"><label class="form-label" for="{{ $prefix }}_type">Type <span class="req">*</span></label>
        <x-form.select id="{{ $prefix }}_type" name="leave_type" x-model="type" required>
            <option value="">Choose</option>
            @foreach(\App\Support\LeaveRules::TYPES as $type => $rule)
                @continue(isset($employee) && ! \App\Support\LeaveRules::allows($employee, $type))
                <option value="{{ $type }}" @selected(old('leave_type') === $type)>{{ $type }}{{ isset($balances[$type]) ? ' ('.$balances[$type]['left'].' days left)' : ($rule['days'] ? ' (up to '.$rule['days'].' days)' : '') }}</option>
            @endforeach
        </x-form.select></div>
    <div><label class="form-label" for="{{ $prefix }}_from">First day <span class="req">*</span></label><x-form.input type="date" id="{{ $prefix }}_from" name="leave_from" x-model="from" required /></div>
    <div><label class="form-label" for="{{ $prefix }}_to">Last day <span class="req">*</span></label><x-form.input type="date" id="{{ $prefix }}_to" name="leave_to" x-model="to" ::min="from" required /></div>
    <div class="sm:col-span-2" x-show="type === @js(\App\Support\LeaveRules::UNTIL_TERM)" x-cloak><label class="form-label" for="{{ $prefix }}_expected">Day the birth was expected <span class="req">*</span></label><x-form.input type="date" id="{{ $prefix }}_expected" name="expected_on" value="{{ old('expected_on') }}" ::required="type === '{{ \App\Support\LeaveRules::UNTIL_TERM }}'" /><p class="form-help">This leave runs until that day. Ordinary maternity leave is asked for on its own after it.</p></div>
    <p class="sm:col-span-2 text-sm text-gray-600">Weekends and holidays count as leave days. <strong x-show="days" x-text="days + (days === 1 ? ' day' : ' days')"></strong></p>
    <div class="sm:col-span-2"><label class="form-label" for="{{ $prefix }}_reason">Reason</label><x-form.textarea id="{{ $prefix }}_reason" name="reason" rows="2">{{ old('reason') }}</x-form.textarea></div>
    @if($office ?? false)<label class="sm:col-span-2 flex items-start gap-2 text-sm"><input type="checkbox" name="is_granted" value="1" class="mt-1"> <span>Give it even if the employee has worked here for less than six months</span></label>@endif
</div>
