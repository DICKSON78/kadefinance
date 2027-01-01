@extends('layouts.app')

@section('title', 'Client - ' . $client->full_name)

@section('content')
<x-page-head icon="ph-user-circle" title="{{ $client->full_name }}" subtitle="{{ $client->client_no }}" :backUrl="route('clients.index')">
    <x-slot:actions>
        @can('crm.use')<a href="{{ route('crm.timeline', $client) }}" class="kade-btn kade-btn-outline"><i class="ph ph-clock-counter-clockwise"></i><span>Story</span></a>@endcan
        <a href="{{ route('clients.statement', $client) }}" class="kade-btn kade-btn-outline"><i class="ph ph-file-text"></i><span>Statement</span></a>
        @if(! $client->died_on && auth()->user()->can('loans.apply'))
        <a href="{{ route('loans.create', ['client_id' => $client->id]) }}" class="kade-btn kade-btn-primary">
            <i class="ph ph-coins"></i>
            <span>Issue Loan</span>
        </a>
        @endif
        @can('clients.manage')
        <a href="{{ route('clients.edit', $client) }}" class="kade-btn kade-btn-outline">
            <i class="ph ph-pencil-simple"></i>
            <span>Edit</span>
        </a>
        @can('clients.move')<a href="{{ route('clients.moves', ['client' => $client->id]) }}" class="kade-btn kade-btn-outline"><i class="ph ph-arrows-left-right"></i><span>Move</span></a>@endcan
        @if(! $client->died_on && auth()->user()->can('savings.waive'))<button type="button" class="kade-btn kade-btn-outline" onclick="openModal('deathModal')"><i class="ph ph-flower-lotus"></i><span>Died</span></button>@endif
        @if(! $client->died_on && ! $client->left_on)<button type="button" class="kade-btn kade-btn-outline" onclick="openModal('leftModal')"><i class="ph ph-sign-out"></i><span>Left</span></button>@endif
        <x-record-actions kind="client" :record="$client" labels />
        @endcan
    </x-slot:actions>
</x-page-head>

<!-- Status hero -->
<x-hero :of="$client" :title="$client->full_name" :over="$client->occupation ?? 'Client'" :status="$client->died_on ? 'Died' : ($client->is_active ? 'Active' : 'Inactive')" :tone="$client->is_active ? 'green' : 'gray'"
    :facts="[['ph-hash', $client->client_no], ['ph-phone', $client->phone.($client->phone2 ? ' / '.$client->phone2 : '')], ['ph-envelope-simple', $client->email], ['ph-map-pin', implode(', ', array_filter([$client->region?->name, $client->district?->name]))], ['ph-hand-coins', $nextLoan]]" :profile="$client->died_on ? null : $profile" />

@if(! $client->died_on && $profile['missing'])
<section class="card profile-gap mb-4">
    <p class="font-semibold">Missing in the profile</p>
    <ul>@foreach($profile['missing'] as $part)<li><i class="ph ph-circle-dashed" aria-hidden="true"></i> {{ $part }}</li>@endforeach</ul>
    @can('clients.manage')<a href="{{ route('clients.edit', $client) }}" class="kade-btn kade-btn-primary kade-btn-sm"><i class="ph ph-pencil-simple"></i> Complete the profile</a>@endcan
</section>
@endif

@if($client->died_on)<div class="notice notice-warning mb-4"><i class="ph ph-flower-lotus"></i><span>This client died on {{ $client->died_on->format('d M Y') }}. @can('savings.view')<a class="font-semibold underline" href="{{ route('savings.estate', $client) }}">Open the estate</a>@endcan</span></div>@endif
@if(! $client->died_on && auth()->user()->can('savings.waive'))
    <x-modal id="deathModal" icon="ph-flower-lotus" title="The client has died" subtitle="Nothing moves on the accounts any more until the heirs are paid"><form method="POST" action="{{ route('savings.estate.store', $client) }}" class="space-y-4">@csrf
        <x-field label="Date of death" name="died_on" required><x-form.input type="date" id="died_on" name="died_on" max="{{ today()->toDateString() }}" required /></x-field>
        <x-field label="Number of the death certificate" name="death_certificate_no" hint="Keep a copy under Papers and letters" required><x-form.input id="death_certificate_no" name="death_certificate_no" maxlength="100" required /></x-field>
        @include('insurer._buttons', ['modal' => 'deathModal', 'label' => 'Save'])</form></x-modal>
@endif

@if($client->left_on)<div class="notice notice-info mb-4 flex-wrap justify-between"><span><strong>Left on {{ $client->left_on->format('d M Y') }}.</strong> {{ \App\Models\Client::LEFT_FOR[$client->left_reason] ?? '' }}{{ $client->left_note ? '. '.$client->left_note : '' }}</span>@can('clients.manage')<form method="POST" action="{{ route('crm.back', $client) }}">@csrf @method('DELETE')<button class="kade-btn kade-btn-outline kade-btn-sm">They came back</button></form>@endcan</div>@endif
@can('clients.manage')
    @if(! $client->wants_offers)<x-modal id="offersModal" icon="ph-tag" title="They agreed to offers" subtitle="{{ $client->full_name }}"><form method="POST" action="{{ route('clients.offers', $client) }}" class="space-y-4">@csrf<input type="hidden" name="wants_offers" value="1"><x-field label="How they agreed" name="how" required><x-form.select id="how" name="how">@foreach(\App\Http\Controllers\CampaignController::AGREED_HOW as $how)<option>{{ $how }}</option>@endforeach</x-form.select></x-field>@include('insurer._buttons', ['modal' => 'offersModal', 'label' => 'Save'])</form></x-modal>@endif
    @if(! $client->left_on && ! $client->died_on)<x-modal id="leftModal" icon="ph-sign-out" title="The client left" subtitle="{{ $client->full_name }}"><form method="POST" action="{{ route('crm.left', $client) }}" class="space-y-4">@csrf
        <div class="grid sm:grid-cols-2 gap-4"><x-field label="Why" name="left_reason" required><x-form.select id="left_reason" name="left_reason" required><option value="">Choose</option>@foreach(\App\Models\Client::LEFT_FOR as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</x-form.select></x-field><x-field label="Day" name="left_on" required><x-form.input type="date" id="left_on" name="left_on" max="{{ today()->toDateString() }}" value="{{ today()->toDateString() }}" required /></x-field></div>
        <x-field label="What they said" name="left_note"><x-form.textarea id="left_note" name="left_note" rows="2" maxlength="255" /></x-field>@include('insurer._buttons', ['modal' => 'leftModal', 'label' => 'Save'])</form></x-modal>@endif
@endcan

<!-- Stats -->
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <x-stat-card icon="ph-invoice" tone="brand" label="Total Loans" value="TZS {{ number_format($totalLoans) }}" :hint2="$client->loans->count().' '.Str::plural('loan', $client->loans->count()).' asked for'" />
    <x-stat-card icon="ph-warning" tone="red" label="Outstanding Balance" value="TZS {{ number_format($outstanding) }}" :hint2="$client->loans->whereIn('status', ['Disbursed', 'Active'])->count().' running now'" />
    <x-stat-card icon="ph-piggy-bank" tone="green" label="Total Savings" value="TZS {{ number_format($client->savingsAccounts->sum('balance')) }}" :hint2="$client->savingsAccounts->count().' '.Str::plural('account', $client->savingsAccounts->count())" />
    <x-stat-card icon="ph-clock-countdown" label="Days late" :value="number_format($daysLate)" :hint2="$daysLate > 0 ? 'On the oldest payment due' : 'Nothing is late'" />
</div>

@php
    $tabs = [
        'loans' => ['Loans', 'ph-hand-coins', $client->loans->count() + $client->sharedLoans->count()],
        'savings' => ['Savings', 'ph-piggy-bank', $client->savingsAccounts->count() + $client->fixedDeposits->count() + $client->recurringDeposits->count()],
        'profile' => ['Profile', 'ph-user', 0],
        'checks' => ['Checks', 'ph-identification-card', 0],
        'papers' => ['Papers and letters', 'ph-folder-open', $client->letters->count() + $client->documents->count()],
    ];
@endphp
{{-- A form sent from a tab brings the user back to the same tab. --}}
<div x-data="{
        tab: 'loans', names: @js(array_keys($tabs)), kept: 'client-tab-{{ $client->id }}',
        init() {
            this.open(location.hash.slice(1) || sessionStorage.getItem(this.kept));
            sessionStorage.removeItem(this.kept);
        },
        open(name) { if (this.names.includes(name)) { this.tab = name; } },
        show(name) { this.tab = name; history.replaceState(null, '', '#' + name); },
    }" @submit="sessionStorage.setItem(kept, tab)" @hashchange.window="open(location.hash.slice(1))">
    <div class="flex gap-2 mb-4 overflow-x-auto pb-1 no-print" role="tablist" aria-label="Client sections">
        @foreach($tabs as $key => [$label, $icon, $number])
            <button type="button" role="tab" id="tab-{{ $key }}" aria-controls="panel-{{ $key }}" class="kade-chip shrink-0 !px-4 !py-2 !text-sm {{ $loop->first ? 'active' : '' }}"
                    :class="{ active: tab === '{{ $key }}' }" :aria-selected="tab === '{{ $key }}'" @click="show('{{ $key }}')">
                <i class="ph {{ $icon }}"></i> {{ $label }}@if($number) <span class="opacity-70">{{ $number }}</span>@endif
            </button>
        @endforeach
    </div>

    <div role="tabpanel" id="panel-loans" aria-labelledby="tab-loans" x-show="tab === 'loans'" class="space-y-4">
        <!-- Loans -->
        <x-data-card title="Loans" :count="$client->loans->count()">
            <x-slot:actions>
                @can('loans.apply')
                <a href="{{ route('loans.create', ['client_id' => $client->id]) }}" class="kade-btn kade-btn-primary kade-btn-sm">Add</a>
                @endcan
            </x-slot:actions>

            <table class="kade-table">
                <thead>
                    <tr>
                        <th>Number</th>
                        <th class="text-right">Amount</th>
                        <th>Next Payment</th>
                        <th>Status</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($client->loans as $loan)
                    <tr>
                        <td class="font-semibold" style="color:#4E5186;">{{ $loan->loan_no }}</td>
                        <td class="text-right tabular-nums">TZS {{ number_format($loan->applied_amount) }}</td>
                        <td class="text-gray-500">{{ $loan->nextInstallment?->due_date?->format('d M Y') ?? '—' }}</td>
                        <td>
                            @php
                                $map = ['Pending'=>'amber','Approved_Level1'=>'blue','Approved'=>'blue','Disbursed'=>'brand','Active'=>'green','Rejected'=>'red','Paid'=>'green','Bad'=>'red','Written_Off'=>'gray'];
                            @endphp
                            <span class="badge badge-{{ $map[$loan->status] ?? 'gray' }}">{{ str_replace('_', ' ', $loan->status) }}</span>
                        </td>
                        <td class="text-right">
                            <div class="flex items-center justify-end gap-1.5">
                                <a href="{{ route('loans.show', $loan) }}"
                                   class="kade-icon-btn kade-icon-btn-brand" title="View">
                                    <i class="ph ph-eye"></i>
                                </a>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="5">
                            <x-empty icon="ph-hand-coins" title="No loans recorded yet" subtitle="Loans will appear here once issued." />
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </x-data-card>

        @if($client->sharedLoans->isNotEmpty())
        <x-data-card title="Loans owed together with others" :count="$client->sharedLoans->count()">
            <table class="kade-table"><thead><tr><th>Number</th><th>Borrower</th><th class="text-right">Owed</th><th>Status</th></tr></thead><tbody>
                @foreach($client->sharedLoans as $shared)<tr><td><a class="font-semibold hover:underline" href="{{ route('loans.show', $shared) }}">{{ $shared->loan_no }}</a></td><td><x-person :of="$shared->client" /></td><td class="text-right tabular-nums">{{ number_format(in_array($shared->status, ['Disbursed', 'Active'], true) ? $shared->outstanding_balance : 0) }}</td><td><span class="badge badge-gray">{{ str_replace('_', ' ', $shared->status) }}</span></td></tr>@endforeach
            </tbody></table>
        </x-data-card>
        @endif

        @include('clients._fees', ['fees' => $client->fees])
    </div>

    <div role="tabpanel" id="panel-savings" aria-labelledby="tab-savings" x-show="tab === 'savings'" x-cloak class="space-y-4">
        <!-- Savings accounts -->
        <x-data-card title="Savings Accounts" :count="$client->savingsAccounts->count()">
            <table class="kade-table">
                <thead>
                    <tr>
                        <th>Number</th>
                        <th>Product</th>
                        <th class="text-right">Balance</th>
                        <th>Status</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($client->savingsAccounts as $account)
                    <tr>
                        <td class="font-semibold" style="color:#4E5186;">{{ $account->account_no }}</td>
                        <td>{{ $account->product?->name }}</td>
                        <td class="text-right tabular-nums">TZS {{ number_format($account->balance) }}</td>
                        <td><span class="badge badge-green">{{ $account->status }}</span></td>
                        <td class="text-right">
                            <div class="flex items-center justify-end gap-1.5">
                                <a href="{{ route('savings.show', $account) }}"
                                   class="kade-icon-btn kade-icon-btn-brand" title="View">
                                    <i class="ph ph-eye"></i>
                                </a>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="5">
                            <x-empty icon="ph-piggy-bank" title="No savings accounts" subtitle="Savings accounts will appear here once opened." />
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </x-data-card>

        <!-- Deposits -->
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-6">
            <x-section icon="ph-clock" title="Fixed Deposits" subtitle="Client fixed deposit products">
                <div class="space-y-2">
                    @forelse($client->fixedDeposits as $dep)
                        <div class="flex justify-between items-center p-3 rounded-lg bg-gray-50">
                            <div>
                                <p class="text-sm font-semibold text-gray-900">TZS {{ number_format($dep->principal_amount) }}</p>
                                <p class="text-xs text-gray-400">{{ $dep->status }}</p>
                            </div>
                            <a href="{{ route('savings.fixed_deposits.show', $dep) }}" class="text-xs font-semibold" style="color:#4E5186;">View</a>
                        </div>
                    @empty
                        <p class="text-sm text-gray-400">None</p>
                    @endforelse
                </div>
            </x-section>

            <x-section icon="ph-arrows-clockwise" title="Recurring Deposits" subtitle="Client recurring deposit products">
                <div class="space-y-2">
                    @forelse($client->recurringDeposits as $dep)
                        <div class="flex justify-between items-center p-3 rounded-lg bg-gray-50">
                            <div>
                                <p class="text-sm font-semibold text-gray-900">TZS {{ number_format($dep->balance) }}</p>
                                <p class="text-xs text-gray-400">{{ $dep->status }}</p>
                            </div>
                            <a href="{{ route('savings.recurring_deposits.show', $dep) }}" class="text-xs font-semibold" style="color:#4E5186;">View</a>
                        </div>
                    @empty
                        <p class="text-sm text-gray-400">None</p>
                    @endforelse
                </div>
            </x-section>
        </div>
    </div>

    <div role="tabpanel" id="panel-profile" aria-labelledby="tab-profile" x-show="tab === 'profile'" x-cloak class="grid grid-cols-1 lg:grid-cols-2 gap-4 items-start">
        <div class="space-y-4">
        <x-section icon="ph-identification-card" title="Personal Information" subtitle="Profile and identification details">
            <x-show-row icon="ph-phone" tone="green" label="Phone" value="{{ $client->phone }}{{ $client->phone2 ? ' / ' . $client->phone2 : '' }}" />
            <x-show-row icon="ph-envelope-simple" tone="blue" label="Email" value="{{ $client->email ?? '—' }}" />
            <x-show-row icon="ph-map-pin" tone="brand" label="Address" value="{{ implode(', ', array_filter([$client->address, $client->location])) ?: '—' }}" />
            <x-show-row icon="ph-identification-card" tone="gold" label="ID" value="{{ implode(': ', array_filter([$client->id_type, $client->id_number])) ?: '—' }}" />
            <x-show-row icon="ph-cake" tone="purple" label="Date of Birth" value="{{ $client->date_of_birth?->format('d M Y') ?? '—' }}" />
            <x-show-row icon="ph-buildings" tone="gray" label="Branch" value="{{ $client->branch?->name ?? '—' }}" />
        </x-section>

        <x-section icon="ph-briefcase" title="Work, bank and next of kin">
            @foreach([
                ['ph-briefcase', 'blue', 'Employer', [$client->employer, $client->work_station]],
                ['ph-hash', 'gold', 'Check number, vote and department', [$client->check_no, $client->vote_code, $client->department_code]],
                ['ph-bank', 'green', 'Bank', [$client->bank_name, $client->bank_account_no]],
                ['ph-users', 'purple', 'Next of kin', [$client->next_of_kin_name, $client->next_of_kin_relationship, $client->next_of_kin_phone]],
            ] as [$icon, $tone, $label, $parts])
                <x-show-row :icon="$icon" :tone="$tone" :label="$label" :value="e(implode(', ', array_filter($parts))) ?: '—'" />
            @endforeach
        </x-section>
        @include('clients._family')
        </div>
        <div class="space-y-4">
        <x-section icon="ph-vault" title="Financial Assessment" subtitle="BOT Regulation 38 capacity indicators">
            <x-show-row icon="ph-heart" tone="brand" label="Marital Status" value="{{ $client->marital_status ?? '—' }}" />
            <x-show-row icon="ph-users-three" tone="blue" label="Dependents" value="{{ $client->dependents ? $client->dependents . ' person(s)' : '—' }}" />
            <x-show-row icon="ph-coins" tone="green" label="Monthly Income" value="{{ $client->monthly_income ? 'TZS ' . number_format($client->monthly_income) : '—' }}" />
            <x-show-row icon="ph-receipt" tone="red" label="Monthly Expenses" value="{{ $client->monthly_expenses ? 'TZS ' . number_format($client->monthly_expenses) : '—' }}" />
            <x-show-row icon="ph-warehouse" tone="gold" label="Estimated Assets" value="{{ $client->estimated_assets ? 'TZS ' . number_format($client->estimated_assets) : '—' }}" />
            <x-show-row icon="ph-list-bullets" tone="purple" label="Other Loans" value="{{ $client->other_loan_details ?? '—' }}" />
            <x-show-row icon="ph-eye" tone="{{ $client->is_pep ? 'red' : 'gray' }}" label="PEP Status" value="{{ $client->is_pep ? 'PEP — enhanced due diligence' : 'Not a PEP' }}" />
            <x-show-row icon="ph-signature" tone="{{ $client->consent_shared ? 'green' : 'gray' }}" label="Data-Sharing Consent" value="{{ $client->consent_shared ? 'Consented ' . ($client->consent_date?->format('d M Y') ?? '') : 'Not consented' }}" />
            <x-show-row icon="ph-megaphone" tone="{{ $client->no_campaigns ? 'gray' : 'green' }}" label="Campaign messages" value="{{ $client->no_campaigns ? 'Does not want them' : 'Gets them' }}" />
            @can('clients.manage')<form method="POST" action="{{ route('clients.messages', $client) }}" class="pt-3">@csrf<input type="hidden" name="no_campaigns" value="{{ $client->no_campaigns ? 0 : 1 }}"><button class="kade-btn kade-btn-outline kade-btn-sm">{{ $client->no_campaigns ? 'Send campaign messages again' : 'Stop campaign messages' }}</button></form>@endcan
            <x-show-row icon="ph-tag" tone="{{ $client->wants_offers ? 'green' : 'gray' }}" label="Offers and news" value="{{ $client->wants_offers ? 'Agreed on '.$client->offers_agreed_at?->format('d M Y').', '.mb_strtolower($client->offers_agreed_how ?? '') : 'Has not agreed' }}" />
            @if($client->broughtBy)<x-show-row icon="ph-user-plus" tone="blue" label="Brought by" value="{{ $client->broughtBy->full_name.', '.$client->broughtBy->client_no }}" />@endif
            @can('clients.manage')@if($client->wants_offers)<form method="POST" action="{{ route('clients.offers', $client) }}" class="pt-3">@csrf<input type="hidden" name="wants_offers" value="0"><button class="kade-btn kade-btn-outline kade-btn-sm">Stop offers</button></form>
            @elseif(! $client->no_campaigns)<div class="pt-3"><button type="button" class="kade-btn kade-btn-outline kade-btn-sm" onclick="openModal('offersModal')">They agreed to offers</button></div>@endif @endcan
        </x-section>

        <x-section icon="ph-users-three" title="Groups & Centers" subtitle="Memberships held by this client">
            @if($groupDebts['owed'] > 0)<p class="notice {{ $groupDebts['late'] > 0 ? 'notice-danger' : 'notice-info' }} mb-3">Owes TZS {{ number_format($groupDebts['owed']) }} to {{ implode(', ', $groupDebts['groups']) }}{{ $groupDebts['late'] > 0 ? ', and is late with TZS '.number_format($groupDebts['late']) : '' }}.</p>@elseif($groupDebts['isHidden'])<p class="text-sm text-gray-600 mb-3">What is owed to the group is not shown, because the consent to share credit information is not signed.</p>@endif
            <p class="text-xs font-medium text-gray-400 mb-2">GROUPS</p>
            @forelse($client->groups as $group)
                <a href="{{ route('clients.groups.show', $group) }}" class="block mb-2 p-3 rounded-lg border border-gray-200 hover:border-[#4E5186] transition-colors">
                    <p class="text-sm font-semibold text-gray-900">{{ $group->name }}</p>
                    <p class="text-xs text-gray-400">{{ $group->code }}</p>
                </a>
            @empty
                <p class="text-sm text-gray-400">No groups</p>
            @endforelse
            <p class="text-xs font-medium text-gray-400 mb-2 mt-4">CENTERS</p>
            @forelse($client->centers as $center)
                <a href="#" class="block mb-2 p-3 rounded-lg border border-gray-200 hover:border-[#4E5186] transition-colors">
                    <p class="text-sm font-semibold text-gray-900">{{ $center->name }}</p>
                </a>
            @empty
                <p class="text-sm text-gray-400">No centers</p>
            @endforelse
        </x-section>
        </div>
    </div>

    <div role="tabpanel" id="panel-checks" aria-labelledby="tab-checks" x-show="tab === 'checks'" x-cloak class="grid grid-cols-1 lg:grid-cols-2 gap-4 items-start">
        @include('clients._checks')
    </div>

    <div role="tabpanel" id="panel-papers" aria-labelledby="tab-papers" x-show="tab === 'papers'" x-cloak class="space-y-4">
        @include('partials.documents', ['kind' => 'client', 'owner' => $client, 'title' => 'Photos and papers', 'types' => \App\Models\Document::CLIENT_TYPES, 'canAdd' => auth()->user()->can('clients.manage'), 'canDelete' => auth()->user()->can('clients.manage')])
        @include('letters._list', ['letters' => $client->letters, 'templates' => $letterTemplates, 'loan' => null])
        <x-extra-forms kind="client" :record="$client" />
        @if($surveys->isNotEmpty() || $client->surveyReplies->isNotEmpty())<section class="card p-5">
            <div class="flex flex-wrap items-center justify-between gap-3 mb-4"><h2 class="font-semibold">Surveys</h2>@can('clients.manage')<div class="flex flex-wrap gap-2">@foreach($surveys as $survey)<a href="{{ route('surveys.ask', [$survey, $client]) }}" class="kade-btn kade-btn-outline kade-btn-sm">{{ $survey->name }}</a>@endforeach</div>@endcan</div>
            <ul class="space-y-2 text-sm">@forelse($client->surveyReplies->sortByDesc('taken_on')->take(10) as $reply)<li class="flex flex-wrap justify-between gap-x-4"><span>{{ $reply->taken_on->format('d M Y') }}, {{ $reply->survey?->name }}</span><span class="font-medium">{{ $reply->score }} points{{ $reply->band ? ', '.$reply->band : '' }}{{ $reply->likelihood !== null ? ' ('.round($reply->likelihood, 1).'%)' : '' }}</span></li>@empty<li class="text-gray-600">Not asked yet.</li>@endforelse</ul></section>@endif
    </div>
</div>
@include('clients._family_modals')
@endsection
