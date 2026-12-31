@extends('layouts.app')

@section('title', 'Council loan, '.$group->name.' - FedhaDesk')

@section('content')
@php
    use App\Support\Money;
    $profile = $group->council_profile ?? [];
    $value = fn (string $key) => old($key, $profile[$key] ?? '');
    $savings = $assessment['savings'];
    $states = ['met' => ['ph-check-circle', '#15803d', 'Met'], 'missing' => ['ph-question', '#b45309', 'Missing'], 'not_met' => ['ph-x-circle', '#dc2626', 'Not met'], 'review' => ['ph-scales', '#5F6299', 'Council decides']];
    $grades = ['good' => 'green', 'fair' => 'amber', 'weak' => 'red', 'none' => 'gray'];
    $members = $group->vicobaMembers->filter(fn ($member) => $member->is_active && $member->client);
    $answers = ['' => 'Not asked', '1' => 'Yes', '0' => 'No'];
@endphp
@include('partials.module-tabs', ['module' => 'vicoba', 'vicobaGroup' => $group])

<x-dashboard :title="$group->name.': council loan'" subtitle="What the council asks for, and what this group's own records show.">
    <x-slot:actions>
        <a href="{{ route('vicoba.council.show', [$group, 'view' => 'pdf']) }}" data-look="pdf" data-look-url="{{ route('vicoba.council.show', [$group, 'view' => 'pdf']) }}" data-look-name="Report for the council, {{ $group->name }}" class="kade-btn kade-btn-primary"><i class="ph ph-file-pdf"></i> Report for the council</a>
    </x-slot:actions>

    <x-slot:banner><x-hero class="!mb-0" :title="$group->name" over="VICOBA group" :status="$group->cycle_status === 'Active' ? 'Active' : 'Shared out'" :tone="$group->cycle_status === 'Active' ? 'green' : 'gray'" :facts="[['ph-hash', $group->code], ['ph-users', $group->vicobaMembers->where('is_active', true)->count().' members'], ['ph-calendar-blank', 'Cycle '.$group->cycle_number], ['ph-calendar-dots', 'Meets on '.($group->config['meeting_day'] ?? '')]]" /></x-slot:banner>

    <x-slot:figures>
        <x-stat-card icon="ph-check-circle" label="Requirements" :value="$assessment['met'].' of '.count($assessment['requirements'])" :hint2="$statuses[$assessment['status']]" />
        <x-stat-card icon="ph-piggy-bank" label="Saves a month" :value="Money::short($savings['monthly'])" hint2="Average, last 6 months" />
        <x-stat-card icon="ph-money-wavy" label="Loan wanted" :value="$savings['requested'] ? Money::short($savings['requested']) : '—'" :hint2="$savings['months'] ? $savings['months'].' months of saving' : ($savings['requested'] ? 'No savings to compare with' : 'Not recorded')" />
        <x-stat-card icon="ph-star" label="Good results" :value="$assessment['measured'] ? $assessment['strong'].' of '.$assessment['measured'] : '—'" hint2="From the group's books" />
    </x-slot:figures>

    <section class="card">
        <div class="card-header"><h2 class="font-semibold">What the council asks for</h2></div>
        <ul class="divide-y divide-[#E9EBF4]">
            @foreach($assessment['requirements'] as $item)
                @php [$icon, $color, $word] = $states[$item['state']]; @endphp
                <li class="flex items-start gap-3 px-5 py-3">
                    <i class="ph-fill {{ $icon }} text-lg shrink-0" style="color:{{ $color }}"></i>
                    <div class="flex-1 min-w-0 text-sm">
                        <p class="font-medium">{{ $item['label'] }}</p>
                        <p class="text-gray-600 break-words">{{ $item['detail'] }}</p>
                        <p class="text-xs text-gray-500 mt-0.5">
                            @foreach($item['sources'] as $source)
                                <a href="{{ $sources[$source]['url'] }}" target="_blank" rel="noopener" class="underline underline-offset-2">{{ $sources[$source]['label'] }}</a>{{ $loop->last ? '' : ', ' }}
                            @endforeach
                        </p>
                    </div>
                    <span class="text-sm font-medium shrink-0" style="color:{{ $color }}">{{ $word }}</span>
                </li>
            @endforeach
        </ul>
    </section>

    <section class="card">
        <div class="card-header">
            <div>
                <h2 class="font-semibold">How the group handles money</h2>
                <p class="text-sm text-gray-500">Counted from its meetings and loans. The grades are FedhaDesk's own, not a council rule.</p>
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="kade-table">
                <tbody>
                    @foreach($assessment['performance'] as $measure)
                        <tr>
                            <td class="font-medium">{{ $measure['label'] }}</td>
                            <td class="text-gray-600">{{ $measure['detail'] }}</td>
                            <td class="text-right"><span class="badge badge-{{ $grades[$measure['grade']] }}">{{ $measure['value'] }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    <section class="card" id="details">
        <div class="card-header"><h2 class="font-semibold">Group details</h2></div>
        <form method="POST" action="{{ route('vicoba.council.update', $group) }}" class="card-body grid sm:grid-cols-2 gap-4">
            @csrf @method('PUT')
            <x-field label="Category" name="category">
                <x-form.select id="category" name="category">
                    <option value="">Not chosen</option>
                    @foreach(config('council_loans.categories') as $key => $category)
                        <option value="{{ $key }}" @selected($value('category') === $key)>{{ $category['label'] }}</option>
                    @endforeach
                </x-form.select>
            </x-field>
            <x-field label="Amount wanted (TZS)" name="amount_requested"><x-form.input type="number" id="amount_requested" name="amount_requested" min="1" step="any" value="{{ $value('amount_requested') }}" /></x-field>
            <x-field label="Council" name="council"><x-form.input id="council" name="council" maxlength="120" value="{{ $value('council') }}" /></x-field>
            <x-field label="Ward" name="ward"><x-form.input id="ward" name="ward" maxlength="120" value="{{ $value('ward') }}" /></x-field>
            <x-field label="Registration number" name="registration_no"><x-form.input id="registration_no" name="registration_no" maxlength="60" value="{{ $value('registration_no') }}" /></x-field>
            <x-field label="Registered on" name="registered_at"><x-form.input type="date" id="registered_at" name="registered_at" max="{{ today()->toDateString() }}" value="{{ $value('registered_at') }}" /></x-field>
            <x-field label="Bank" name="bank_name"><x-form.input id="bank_name" name="bank_name" maxlength="120" value="{{ $value('bank_name') }}" /></x-field>
            <x-field label="Group account number" name="bank_account_no"><x-form.input id="bank_account_no" name="bank_account_no" maxlength="40" value="{{ $value('bank_account_no') }}" /></x-field>
            <x-field label="TIN" name="tin"><x-form.input id="tin" name="tin" maxlength="30" value="{{ $value('tin') }}" /></x-field>
            <x-field label="Owes an earlier council loan" name="owes_council">
                <x-form.select id="owes_council" name="owes_council">
                    @php $owes = old('owes_council', isset($profile['owes_council']) ? (string) (int) $profile['owes_council'] : ''); @endphp
                    @foreach($answers as $key => $word)
                        <option value="{{ $key }}" @selected((string) $key === (string) $owes)>{{ $word }}</option>
                    @endforeach
                </x-form.select>
            </x-field>
            <div class="sm:col-span-2"><x-field label="Business the group runs or plans" name="activity"><x-form.textarea id="activity" name="activity" rows="2" maxlength="500">{{ $value('activity') }}</x-form.textarea></x-field></div>
            <div class="sm:col-span-2"><x-field label="How the loan will be used" name="loan_purpose"><x-form.textarea id="loan_purpose" name="loan_purpose" rows="2" maxlength="1000">{{ $value('loan_purpose') }}</x-form.textarea></x-field></div>
            <label class="sm:col-span-2 flex items-center gap-2 text-sm"><input type="checkbox" class="accent-[#5F6299]" name="constitution" value="1" @checked($value('constitution'))> The group has a written, registered constitution</label>
            <div class="sm:col-span-2"><button type="submit" class="kade-btn kade-btn-primary">Save details</button></div>
        </form>
    </section>

    <section class="card">
        <div class="card-header">
            <div>
                <h2 class="font-semibold">Members</h2>
                <p class="text-sm text-gray-500">Ask each member the last two questions. The council's report shows totals, not names.</p>
            </div>
        </div>
        <form method="POST" action="{{ route('vicoba.council.members', $group) }}">
            @csrf @method('PUT')
            <div class="overflow-x-auto">
                <table class="kade-table">
                    <thead><tr><th>Member</th><th>Role</th><th>Gender</th><th>Age</th><th>ID number</th><th>Has a disability</th><th>In formal employment</th></tr></thead>
                    <tbody>
                        @forelse($members as $member)
                            @php $client = $member->client; @endphp
                            <tr>
                                <td><x-person :of="$client" :href="route('clients.edit', $client)" /></td>
                                <td>{{ $member->role }}</td>
                                <td>{{ $client->gender ?? 'Missing' }}</td>
                                <td>{{ $client->date_of_birth?->age ?? 'Missing' }}</td>
                                <td>{{ filled($client->id_number) ? 'On file' : 'Missing' }}</td>
                                @foreach(['has_disability' => 'Has a disability', 'is_formally_employed' => 'In formal employment'] as $field => $question)
                                    <td>
                                        <x-form.select name="members[{{ $client->id }}][{{ $field }}]" aria-label="{{ $question }}, {{ $client->full_name }}">
                                            @foreach($answers as $key => $word)
                                                <option value="{{ $key }}" @selected((string) $key === ($client->{$field} === null ? '' : (string) (int) $client->{$field}))>{{ $word }}</option>
                                            @endforeach
                                        </x-form.select>
                                    </td>
                                @endforeach
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-center py-8 text-gray-500">No active members. Add them on the <a href="{{ route('vicoba.show', $group) }}" class="text-[#4E5186] underline">group page</a>.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($members->isNotEmpty())
                <div class="card-body"><button type="submit" class="kade-btn kade-btn-primary">Save members</button></div>
            @endif
        </form>
    </section>

    <x-slot:rail>
        <x-donut-card title="Readiness" :percent="(int) round($assessment['met'] / count($assessment['requirements']) * 100)" color="#6BA8D1" :caption="$statuses[$assessment['status']]" />
        <x-rail-counts title="Still needed" :rows="collect($assessment['requirements'])->whereIn('state', ['missing', 'not_met'])->values()->map(fn ($item, $i) => [$item['label'], $i + 1, '#details'])">Nothing. The group can apply.</x-rail-counts>
        <x-rail-figures title="Paying it back" :rows="[
            ['ph-piggy-bank', '#4E5186', Money::short($savings['yearly']), 'Saved in 12 months at this pace'],
            ['ph-money-wavy', '#C2552F', $savings['requested'] ? Money::short($savings['requested']) : '—', 'Amount wanted, interest-free'],
        ]" />
    </x-slot:rail>
</x-dashboard>
@endsection
