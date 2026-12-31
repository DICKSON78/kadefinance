@can('clients.manage')
@foreach([null, ...$client->family] as $member)
    @php $id = $member ? 'family'.$member->id : 'addFamily'; @endphp
    <x-modal :id="$id" size="lg" icon="ph-users-four" :title="$member ? 'Edit '.$member->full_name : 'Add to the family'"><form method="POST" action="{{ $member ? route('clients.family.update', $member) : route('clients.family.store', $client) }}" class="space-y-4">@csrf @if($member) @method('PUT') @endif
        <div class="grid sm:grid-cols-2 gap-4">
            <div class="sm:col-span-2"><x-field label="Full name" :name="$id.'_name'" required><x-form.input :id="$id.'_name'" name="full_name" maxlength="255" :value="$member?->full_name" required /></x-field></div>
            <x-field label="Relationship" :name="$id.'_rel'" required><x-form.select :id="$id.'_rel'" name="relationship" required>@foreach(\App\Models\FamilyMember::RELATIONSHIPS as $kind)<option value="{{ $kind }}" @selected($member?->relationship === $kind)>{{ $kind }}</option>@endforeach</x-form.select></x-field>
            <x-field label="Gender" :name="$id.'_gender'"><x-form.select :id="$id.'_gender'" name="gender"><option value="">Not written</option>@foreach(['Female', 'Male'] as $kind)<option value="{{ $kind }}" @selected($member?->gender === $kind)>{{ $kind }}</option>@endforeach</x-form.select></x-field>
            <x-field label="Date of birth" :name="$id.'_born'"><x-form.input type="date" :id="$id.'_born'" name="date_of_birth" :max="today()->toDateString()" :value="$member?->date_of_birth?->toDateString()" /></x-field>
            <x-field label="Phone" :name="$id.'_phone'"><x-form.input type="tel" :id="$id.'_phone'" name="phone" maxlength="20" :value="$member?->phone" /></x-field>
            <x-field label="Work" :name="$id.'_work'"><x-form.input :id="$id.'_work'" name="occupation" maxlength="255" :value="$member?->occupation" /></x-field>
            <x-field label="Client number" :name="$id.'_same'" hint="When this person is a client too"><x-form.input :id="$id.'_same'" name="same_client_no" maxlength="50" :value="$member?->asClient?->client_no" /></x-field>
        </div>
        <div class="grid sm:grid-cols-2 gap-4">
            <x-field label="Share as an heir (%)" :name="$id.'_heir'" hint="0 if not an heir. All heirs together come to 100"><x-form.input type="number" :id="$id.'_heir'" name="heir_share" min="0" max="100" step="0.01" :value="$member?->heir_share ?? 0" /></x-field>
            <x-field label="ID number" :name="$id.'_idno'"><x-form.input :id="$id.'_idno'" name="id_number" maxlength="60" :value="$member?->id_number" /></x-field>
        </div>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_dependent" value="1" @checked($member?->is_dependent)> Depends on the client's income</label>
        @include('insurer._buttons', ['modal' => $id, 'label' => $member ? 'Save' : 'Add'])</form></x-modal>
@endforeach
@endcan
