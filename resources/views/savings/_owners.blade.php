{{-- The kind of account and the people on it. $people and $was are what is written now. --}}
@php
    $was = ['kind' => old('kind', $account->kind ?? 'single'), 'needed' => (int) old('signs_needed', $account->signs_needed ?? 1),
        'people' => array_values(old('people', $account->exists ? $account->people->map(fn ($one) => ['client_no' => $one->client?->client_no, 'full_name' => $one->full_name, 'relationship' => $one->relationship, 'phone' => $one->phone, 'id_number' => $one->id_number, 'may_sign' => $one->may_sign])->all() : []))];
@endphp
<div x-data="{ kind: @js($was['kind']), people: @js($was['people']), blank: { client_no: '', full_name: '', relationship: '', phone: '', id_number: '', may_sign: true },
        who: { joint: 'Other owner', minor: 'Guardian', group: 'Person who signs' }, init() { if (this.kind !== 'single' && ! this.people.length) this.add(); }, add() { this.people.push({ ...this.blank }); } }" class="space-y-5">
    <div class="grid md:grid-cols-2 gap-5">
        <x-field label="Kind of account" name="kind" required><x-form.select id="kind" name="kind" x-model="kind" @change="if (kind !== 'single' && ! people.length) add()">@foreach(\App\Models\SavingsAccount::KINDS as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</x-form.select></x-field>
        <div x-show="kind !== 'single'" x-cloak><x-field label="How many must sign" name="signs_needed" hint="For every withdrawal"><x-form.input type="number" id="signs_needed" name="signs_needed" min="1" max="10" value="{{ $was['needed'] }}" /></x-field></div>
        <template x-if="kind === 'group'"><x-field label="Group" name="group_id"><x-form.select id="group_id" name="group_id"><option value="">Not in our list</option>@foreach($groups as $group)<option value="{{ $group->id }}" @selected((int) old('group_id', $account->group_id) === $group->id)>{{ $group->name }}</option>@endforeach</x-form.select></x-field></template>
        <template x-if="kind === 'group'"><x-field label="Name of the group" name="title" hint="Leave empty to use the name from the list"><x-form.input id="title" name="title" maxlength="255" value="{{ old('title', $account->title) }}" /></x-field></template>
    </div>
    <div x-show="kind !== 'single'" x-cloak class="space-y-4">
        <template x-for="(one, index) in people" :key="index">
            <div class="rounded-2xl bg-[#F4F6FD] p-4">
                <div class="flex items-center justify-between mb-3"><strong class="text-sm" x-text="who[kind]"></strong><button type="button" class="kade-icon-btn kade-icon-btn-gray" aria-label="Take this person away" x-show="people.length > 1" @click="people.splice(index, 1)"><i class="ph ph-x"></i></button></div>
                <div class="grid sm:grid-cols-2 gap-3">
                    <label class="text-xs text-gray-600">Client number, if a client<input class="kade-input mt-1" maxlength="50" :name="kind === 'single' ? '' : `people[${index}][client_no]`" x-model="one.client_no"></label>
                    <label class="text-xs text-gray-600">Full name<input class="kade-input mt-1" maxlength="255" :name="kind === 'single' ? '' : `people[${index}][full_name]`" x-model="one.full_name" :required="kind !== 'single' && ! one.client_no"></label>
                    <label class="text-xs text-gray-600"><span x-text="kind === 'group' ? 'Role in the group' : 'Relationship'"></span><input class="kade-input mt-1" maxlength="255" :name="kind === 'single' ? '' : `people[${index}][relationship]`" x-model="one.relationship"></label>
                    <label class="text-xs text-gray-600">Phone<input type="tel" class="kade-input mt-1" maxlength="20" :name="kind === 'single' ? '' : `people[${index}][phone]`" x-model="one.phone"></label>
                    <label class="text-xs text-gray-600">ID number<input class="kade-input mt-1" maxlength="60" :name="kind === 'single' ? '' : `people[${index}][id_number]`" x-model="one.id_number"></label>
                    <label class="flex items-center gap-2 text-sm self-end pb-2"><input type="hidden" :name="kind === 'single' ? '' : `people[${index}][may_sign]`" :value="one.may_sign ? 1 : 0"><input type="checkbox" class="rounded" x-model="one.may_sign"> May sign for money</label>
                </div>
            </div>
        </template>
        <button type="button" class="kade-btn kade-btn-outline kade-btn-sm" x-show="people.length < 10" @click="add()"><i class="ph ph-plus"></i> Add a person</button>
    </div>
</div>
