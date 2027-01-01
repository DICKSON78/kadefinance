{{-- Steps of the form for a new group and for changing one. $group->config holds the rules. --}}
@php $cf = $group->config; $isNew = ! $group->exists; $fines = old('other_fines', $cf['other_fines'] ?: []); @endphp
<x-section icon="ph-users-three" title="Group">
    <div class="grid sm:grid-cols-2 gap-5">
        <div class="sm:col-span-2"><x-field label="Group name" name="name" required :error="$errors->first('name')"><x-form.input name="name" id="name" :value="old('name', $group->name)" placeholder="e.g. Umoja VICOBA" required /></x-field></div>
        <div class="sm:col-span-2"><x-field label="Description" name="description" :error="$errors->first('description')"><x-form.textarea name="description" id="description" rows="2">{{ old('description', $group->description) }}</x-form.textarea></x-field></div>
        @foreach(['branch_id' => ['Branch', $branches], 'center_id' => ['Center', $centers]] as $key => [$label, $places])
            @if($places->isNotEmpty())<x-field :label="$label" :name="$key" :error="$errors->first($key)"><x-form.select :name="$key" :id="$key"><option value="">None</option>@foreach($places as $place)<option value="{{ $place->id }}" @selected((int) old($key, $group->$key) === $place->id)>{{ $place->name }}</option>@endforeach</x-form.select></x-field>@endif
        @endforeach
    </div>
</x-section>
<x-section icon="ph-calendar-dots" title="Meetings" subtitle="When and where the group meets">
    <div class="grid sm:grid-cols-2 gap-5">
        <x-field label="Meets" name="meeting_every" :error="$errors->first('meeting_every')"><x-form.select name="meeting_every" id="meeting_every">@foreach(\App\Support\VicobaRules::EVERY as $key => $label)<option value="{{ $key }}" @selected(old('meeting_every', $cf['meeting_every']) === $key)>{{ $label }}</option>@endforeach</x-form.select></x-field>
        <x-field label="Meeting day" name="meeting_day" :error="$errors->first('meeting_day')"><x-form.select name="meeting_day" id="meeting_day">@foreach(\App\Support\VicobaRules::DAYS as $day)<option value="{{ $day }}" @selected(old('meeting_day', $cf['meeting_day']) === $day)>{{ $day }}</option>@endforeach</x-form.select></x-field>
        <x-field label="Time" name="meeting_time" :error="$errors->first('meeting_time')"><x-form.input type="time" name="meeting_time" id="meeting_time" :value="old('meeting_time', $cf['meeting_time'])" /></x-field>
        <x-field label="Place" name="meeting_place" :error="$errors->first('meeting_place')"><x-form.input name="meeting_place" id="meeting_place" :value="old('meeting_place', $cf['meeting_place'])" maxlength="160" /></x-field>
        <x-field label="This cycle began on" name="cycle_started_at" :error="$errors->first('cycle_started_at')" hint="Meetings and loans are counted from this day"><x-form.input type="date" name="cycle_started_at" id="cycle_started_at" max="{{ today()->toDateString() }}" :value="old('cycle_started_at', $group->cycle_started_at?->toDateString() ?? today()->toDateString())" /></x-field>
        <x-field label="Months in a cycle" name="cycle_months" :error="$errors->first('cycle_months')"><x-form.input type="number" name="cycle_months" id="cycle_months" min="1" max="60" :value="old('cycle_months', $cf['cycle_months'])" /></x-field>
        <x-field label="Months leaders stay in a post" name="leader_months" :error="$errors->first('leader_months')"><x-form.input type="number" name="leader_months" id="leader_months" min="1" max="120" :value="old('leader_months', $cf['leader_months'])" /></x-field>
    </div>
</x-section>
<x-section icon="ph-coins" title="Shares and social fund" subtitle="What members bring to a meeting">
    <div class="grid sm:grid-cols-2 gap-5">
        <x-field label="Value of a share (TZS)" name="share_value" required :error="$errors->first('share_value')" hint="It stays the same for the whole cycle"><x-form.input type="number" name="share_value" id="share_value" min="100" required :value="old('share_value', $cf['share_value'])" /></x-field>
        <x-field label="Social fund at each meeting (TZS)" name="social_fund_amount" required :error="$errors->first('social_fund_amount')"><x-form.input type="number" name="social_fund_amount" id="social_fund_amount" min="0" required :value="old('social_fund_amount', $cf['social_fund_amount'])" /></x-field>
        <x-field label="Fewest shares at a meeting" name="min_shares" :error="$errors->first('min_shares')"><x-form.input type="number" name="min_shares" id="min_shares" min="0" :value="old('min_shares', $cf['min_shares'])" /></x-field>
        <x-field label="Most shares at a meeting" name="max_shares" :error="$errors->first('max_shares')" hint="0 means no limit"><x-form.input type="number" name="max_shares" id="max_shares" min="0" :value="old('max_shares', $cf['max_shares'])" /></x-field>
        <x-field label="Largest emergency loan from the social fund (TZS)" name="emergency_max" :error="$errors->first('emergency_max')" hint="0 means the social fund is not lent"><x-form.input type="number" name="emergency_max" id="emergency_max" min="0" :value="old('emergency_max', $cf['emergency_max'])" /></x-field>
        <x-field label="Most weeks of an emergency loan" name="emergency_weeks" :error="$errors->first('emergency_weeks')"><x-form.input type="number" name="emergency_weeks" id="emergency_weeks" min="1" max="104" :value="old('emergency_weeks', $cf['emergency_weeks'])" /></x-field>
        <x-field label="Interest of an emergency loan (%)" name="emergency_rate" :error="$errors->first('emergency_rate')"><x-form.input type="number" name="emergency_rate" id="emergency_rate" min="0" step="0.5" :value="old('emergency_rate', $cf['emergency_rate'])" /></x-field>
        <x-field label="Social fund when a cycle ends" name="social_at_end" :error="$errors->first('social_at_end')"><x-form.select name="social_at_end" id="social_at_end"><option value="keep" @selected(old('social_at_end', $cf['social_at_end']) === 'keep')>Stays for the next cycle</option><option value="share" @selected(old('social_at_end', $cf['social_at_end']) === 'share')>Is divided equally</option></x-form.select></x-field>
    </div>
</x-section>
<x-section icon="ph-hand-coins" title="Loans" subtitle="What a member can borrow from the group">
    <div class="grid sm:grid-cols-2 gap-5">
        <x-field label="Largest loan, times the shares" name="max_loan_multiple" :error="$errors->first('max_loan_multiple')"><x-form.input type="number" name="max_loan_multiple" id="max_loan_multiple" min="1" step="0.5" :value="old('max_loan_multiple', $cf['max_loan_multiple'])" /></x-field>
        <x-field label="Weeks to repay" name="cycle_weeks" :error="$errors->first('cycle_weeks')"><x-form.input type="number" name="cycle_weeks" id="cycle_weeks" min="1" :value="old('cycle_weeks', $cf['cycle_weeks'])" /></x-field>
        <x-field label="Interest (%)" name="interest_rate" :error="$errors->first('interest_rate')"><x-form.input type="number" name="interest_rate" id="interest_rate" min="0" step="0.5" :value="old('interest_rate', $cf['interest_rate'])" /></x-field>
        <x-field label="Interest is asked" name="interest_per" :error="$errors->first('interest_per')"><x-form.select name="interest_per" id="interest_per"><option value="loan" @selected(old('interest_per', $cf['interest_per']) === 'loan')>Once for the whole loan</option><option value="month" @selected(old('interest_per', $cf['interest_per']) === 'month')>For every four weeks of the loan</option></x-form.select></x-field>
        <x-field label="Guarantors for a loan request" name="guarantors_needed" :error="$errors->first('guarantors_needed')"><x-form.input type="number" name="guarantors_needed" id="guarantors_needed" min="0" max="10" :value="old('guarantors_needed', $cf['guarantors_needed'])" /></x-field>
        <x-field label="Before a loan is given" name="loans_need_request" :error="$errors->first('loans_need_request')"><x-form.select name="loans_need_request" id="loans_need_request"><option value="0" @selected(! old('loans_need_request', $cf['loans_need_request']))>The meeting decides at once</option><option value="1" @selected((bool) old('loans_need_request', $cf['loans_need_request']))>A request must be agreed to first</option></x-form.select></x-field>
    </div>
</x-section>
<x-section icon="ph-gavel" title="Fines" subtitle="A fine is owed until it is paid or let go">
    <div class="grid sm:grid-cols-2 gap-5" x-data="{ rows: @js(array_values($fines) ?: [['name' => '', 'amount' => '']]) }">
        <x-field label="Absent (TZS)" name="fine_amount" :error="$errors->first('fine_amount')"><x-form.input type="number" name="fine_amount" id="fine_amount" min="0" :value="old('fine_amount', $cf['fine_amount'])" /></x-field>
        <x-field label="Late (TZS)" name="late_fine" :error="$errors->first('late_fine')"><x-form.input type="number" name="late_fine" id="late_fine" min="0" :value="old('late_fine', $cf['late_fine'])" /></x-field>
        <div class="sm:col-span-2"><x-field label="Money from fines goes to" name="fines_to" :error="$errors->first('fines_to')"><x-form.select name="fines_to" id="fines_to"><option value="loan_fund" @selected(old('fines_to', $cf['fines_to']) === 'loan_fund')>The loan fund, and is shared out as profit</option><option value="social_fund" @selected(old('fines_to', $cf['fines_to']) === 'social_fund')>The social fund</option></x-form.select></x-field></div>
        <div class="sm:col-span-2 space-y-2">
            <p class="form-label">Other fines</p>
            <template x-for="(row, at) in rows" :key="at">
                <div class="flex gap-2">
                    <input class="kade-input flex-1 min-w-0" :name="`other_fines[${at}][name]`" x-model="row.name" maxlength="80" placeholder="e.g. Phone rang in the meeting" aria-label="Reason of the fine">
                    <input class="kade-input !w-32" type="number" min="1" :name="`other_fines[${at}][amount]`" x-model="row.amount" placeholder="TZS" aria-label="Amount of the fine">
                    <button type="button" class="kade-icon-btn kade-icon-btn-red" aria-label="Remove this fine" @click="rows.splice(at, 1); if (! rows.length) rows.push({ name: '', amount: '' })"><i class="ph ph-trash"></i></button>
                </div>
            </template>
            @foreach(['other_fines.*.name', 'other_fines.*.amount'] as $key)@error($key)<p class="form-error">{{ $message }}</p>@enderror @endforeach
            <button type="button" class="kade-btn kade-btn-outline kade-btn-sm" @click="rows.push({ name: '', amount: '' })"><i class="ph ph-plus"></i> Another fine</button>
        </div>
    </div>
</x-section>
