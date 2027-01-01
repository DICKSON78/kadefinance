@extends('layouts.app')

@section('title', 'Add members - FedhaDesk')

@section('content')
<x-page-head title="Add members" :subtitle="$group->name.' has '.$count.' active members'" :backUrl="route('vicoba.members', ['group' => $group->id])" />
@if($count < \App\Support\VicobaRules::MEMBERS[0])<p class="notice notice-info mb-4">A group needs {{ \App\Support\VicobaRules::MEMBERS[0] }} to {{ \App\Support\VicobaRules::MEMBERS[1] }} members to be registered (GN 678 of 2019).@if($room !== null) Your plan has room for {{ number_format($room) }} more people.@endif</p>@endif

<form method="POST" action="{{ route('vicoba.members.store', $group) }}" class="space-y-4" x-data="{ people: @js(array_values(old('people', array_fill(0, 5, ['first_name' => '', 'last_name' => '', 'gender' => '', 'phone' => '', 'id_number' => '', 'date_of_birth' => '', 'consent' => false])))) }">
    @csrf
    <section class="card">
        <div class="card-header"><h2 class="font-semibold">New people</h2><button type="button" class="kade-btn kade-btn-outline kade-btn-sm" @click="Array.from({ length: 5 }).forEach(() => people.push({ first_name: '', last_name: '', gender: '', phone: '', id_number: '', date_of_birth: '', consent: false }))"><i class="ph ph-plus"></i> Five more rows</button></div>
        <div class="overflow-x-auto"><table class="kade-table">
            <thead><tr><th>First name</th><th>Last name</th><th>Gender</th><th>Phone</th><th>NIDA number</th><th>Born</th><th class="!whitespace-normal min-w-32">Signed the consent</th></tr></thead>
            <tbody>
                <template x-for="(person, at) in people" :key="at">
                    <tr>
                        <td class="min-w-40"><input class="kade-input" :name="`people[${at}][first_name]`" x-model="person.first_name" maxlength="100" :aria-label="`First name, row ${at + 1}`"></td>
                        <td class="min-w-40"><input class="kade-input" :name="`people[${at}][last_name]`" x-model="person.last_name" maxlength="100" :required="person.first_name !== ''" :aria-label="`Last name, row ${at + 1}`"></td>
                        <td class="min-w-32"><select class="kade-input" :name="`people[${at}][gender]`" x-model="person.gender" :required="person.first_name !== ''" :aria-label="`Gender, row ${at + 1}`"><option value=""></option><option value="Female">Female</option><option value="Male">Male</option></select></td>
                        <td class="min-w-40"><input class="kade-input" type="tel" :name="`people[${at}][phone]`" x-model="person.phone" maxlength="20" placeholder="0712 345 678" :required="person.first_name !== ''" :aria-label="`Phone, row ${at + 1}`"></td>
                        <td class="min-w-48"><input class="kade-input" :name="`people[${at}][id_number]`" x-model="person.id_number" maxlength="60" :aria-label="`NIDA number, row ${at + 1}`"></td>
                        <td class="min-w-40"><input class="kade-input" type="date" :name="`people[${at}][date_of_birth]`" x-model="person.date_of_birth" max="{{ today()->subYears(\App\Support\VicobaRules::ADULT)->toDateString() }}" :aria-label="`Date of birth, row ${at + 1}`"></td>
                        <td class="text-center"><input type="checkbox" value="1" :name="`people[${at}][consent]`" x-model="person.consent" :aria-label="`Signed the consent, row ${at + 1}`"></td>
                    </tr>
                </template>
            </tbody>
        </table></div>
        <p class="px-5 py-3 text-sm text-gray-600 border-t border-gray-100">Members are at least {{ \App\Support\VicobaRules::ADULT }} years old. Each one signs that what they owe may be shown to lenders and credit bureaus (regulation 27 of GN 678 of 2019).</p>
        @if($errors->hasAny(['people.*']))<ul class="p-4 space-y-1">@foreach($errors->get('people.*') as $key => $messages)<li class="form-error">Row {{ (int) explode('.', $key)[1] + 1 }}: {{ $messages[0] }}</li>@endforeach</ul>@endif
    </section>

    @if($clients->isNotEmpty())
    <section class="card p-5" x-data="{ q: '' }">
        <div class="flex flex-wrap items-center justify-between gap-3 mb-3"><h2 class="font-semibold">Already registered in the institution</h2><input type="search" class="kade-input !w-64" x-model="q" placeholder="Search a name" aria-label="Search a client"></div>
        <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-x-4 gap-y-1 max-h-72 overflow-y-auto">
            @foreach($clients as $client)<label class="flex items-center gap-2 py-1 text-sm cursor-pointer" x-show="@js(mb_strtolower($client->full_name)).includes(q.toLowerCase())"><input type="checkbox" name="client_ids[]" value="{{ $client->id }}" @checked(in_array($client->id, old('client_ids', [])))> {{ $client->full_name }} <span class="text-gray-500">{{ $client->client_no }}</span></label>@endforeach
        </div>
    </section>
    @endif
    <div class="flex justify-end"><button type="submit" class="kade-btn kade-btn-primary"><i class="ph ph-user-plus"></i> Add to the group</button></div>
</form>
@endsection
