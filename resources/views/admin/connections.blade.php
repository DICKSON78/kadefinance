@extends('layouts.app')

@section('title', 'Connections - FedhaDesk')

@section('content')
@php
    use App\Models\ApiToken;
    use App\Services\Webhooks;
    $tones = ['Sent' => 'green', 'Waiting' => 'amber', 'Failed' => 'red'];
@endphp
@include('partials.module-tabs', ['module' => 'admin'])
<x-page-head title="Connections" subtitle="Other systems that work with this one: a website, a phone app, a bank" />

@foreach(['new_key' => ['Copy the key now. It is not shown again.', 'The other system sends it with every request.'], 'new_secret' => ['Copy the secret now. It is not shown again.', 'The other system uses it to check that a message is really from here.']] as $name => [$title, $about])
    @if(session($name))
        <div class="notice notice-warning mb-4" x-data="{ copied: false }"><span class="min-w-0"><strong>{{ $title }}</strong> {{ $about }}<span class="flex flex-wrap items-center gap-2 mt-2"><code class="font-mono text-sm break-all bg-white rounded-lg px-3 py-2">{{ session($name) }}</code><button type="button" class="kade-btn kade-btn-outline kade-btn-sm" @click="navigator.clipboard.writeText(@js(session($name))); copied = true" x-text="copied ? 'Copied' : 'Copy'">Copy</button></span></span></div>
    @endif
@endforeach

<section class="card mb-4">
    <div class="card-header"><div><h2 class="font-semibold">Keys</h2><p class="text-sm text-gray-600">A key lets another system in at {{ url('/api/v1') }}. It never does more than the person who made it.</p></div><button type="button" class="kade-btn kade-btn-primary kade-btn-sm" onclick="openModal('key')"><i class="ph ph-plus"></i> Make a key</button></div>
    <div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table">
        <thead><tr><th data-mark="ph-plugs-connected">Name</th><th>May</th><th>Made by</th><th>Last used</th><th>Ends</th><th></th></tr></thead>
        <tbody>@forelse($tokens as $token)
            <tr><td><span class="font-medium">{{ $token->name }}</span><span class="block text-xs text-gray-600 font-mono">{{ $token->hint }}…</span></td><td class="!whitespace-normal min-w-52">{{ collect($token->permissions)->map(fn ($one) => ApiToken::ABILITIES[$one]['label'] ?? $one)->implode(', ') }}</td><td>{{ $token->user?->name }}</td><td>{{ $token->last_used_at?->format('d M Y H:i') ?? 'Never' }}</td><td>{{ $token->expires_at?->format('d M Y') ?? 'Never' }}</td>
                <td class="text-right">@if($token->works())<form method="POST" action="{{ route('connections.keys.destroy', $token->id) }}" data-confirm="Stop {{ $token->name }}? The other system can no longer come in.">@csrf @method('DELETE')<button type="submit" class="kade-btn kade-btn-outline kade-btn-xs">Stop</button></form>@else<span class="badge badge-gray">Stopped</span>@endif</td></tr>
        @empty<tr><td colspan="6"><x-empty icon="ph-key" title="No keys yet" subtitle="Make one when another system has to read or record something here." /></td></tr>@endforelse</tbody>
    </table></div>
</section>

<section class="card mb-4">
    <div class="card-header"><div><h2 class="font-semibold">Addresses we tell</h2><p class="text-sm text-gray-600">When something happens here, a signed message goes to these addresses.</p></div><button type="button" class="kade-btn kade-btn-primary kade-btn-sm" onclick="openModal('address')"><i class="ph ph-plus"></i> Add address</button></div>
    <div class="divide-y divide-[#EDF0F9]">@forelse($endpoints as $endpoint)
        <div class="px-5 py-4 flex flex-wrap items-center justify-between gap-3 text-sm"><div class="min-w-0"><p class="font-medium break-all">{{ $endpoint->url }}</p><p class="text-gray-600">{{ collect($endpoint->events)->map(fn ($event) => Webhooks::EVENTS[$event] ?? $event)->implode(', ') }}</p>
            <p class="mt-1.5 flex gap-1.5"><span class="badge badge-{{ $endpoint->is_active ? 'green' : 'gray' }}">{{ $endpoint->is_active ? 'On' : 'Off' }}</span>@if($endpoint->waiting)<span class="badge badge-amber">{{ $endpoint->waiting }} waiting</span>@endif @if($endpoint->failed)<span class="badge badge-red">{{ $endpoint->failed }} failed</span>@endif</p></div>
            <div class="flex gap-2"><form method="POST" action="{{ route('connections.addresses.toggle', $endpoint) }}">@csrf<button type="submit" class="kade-btn kade-btn-outline kade-btn-sm">{{ $endpoint->is_active ? 'Turn off' : 'Turn on' }}</button></form><form method="POST" action="{{ route('connections.addresses.destroy', $endpoint) }}" data-confirm="Remove this address and its messages?">@csrf @method('DELETE')<button type="submit" class="kade-icon-btn kade-icon-btn-red" aria-label="Remove"><i class="ph ph-trash"></i></button></form></div></div>
    @empty<x-empty icon="ph-broadcast" title="Nobody is told yet" subtitle="Add the address of a system that wants to know when a loan is paid out or repaid." />@endforelse</div>
</section>

@if($deliveries->isNotEmpty())
<section class="card">
    <div class="card-header"><h2 class="font-semibold">Messages</h2></div>
    <x-list-tools :rows="$deliveries" /><div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table">
        <thead><tr><th>When</th><th>What</th><th>To</th><th>Status</th><th></th></tr></thead>
        <tbody>@foreach($deliveries as $delivery)
            <tr><td>{{ $delivery->created_at->format('d M Y H:i') }}</td><td>{{ Webhooks::EVENTS[$delivery->event] ?? $delivery->event }}</td><td>{{ parse_url((string) $delivery->endpoint?->url, PHP_URL_HOST) }}</td><td><span class="badge badge-{{ $tones[$delivery->status] }}">{{ $delivery->status }}</span>@if($delivery->problem)<span class="block text-xs text-gray-600 mt-1">{{ $delivery->problem }}{{ $delivery->next_try_at ? ' Next try '.$delivery->next_try_at->format('H:i').'.' : '' }}</span>@endif</td>
                <td class="text-right">@if($delivery->status !== 'Sent')<form method="POST" action="{{ route('connections.messages.send', $delivery) }}">@csrf<button type="submit" class="kade-btn kade-btn-outline kade-btn-xs">Send now</button></form>@endif</td></tr>
        @endforeach</tbody>
    </table></div>
    @if($deliveries->hasPages())<div class="px-5 py-4">{{ $deliveries->links() }}</div>@endif
</section>
@endif

<details class="card mt-4 group">
    <summary class="card-header cursor-pointer list-none"><div><h2 class="font-semibold">For whoever builds the other system</h2><p class="text-sm text-gray-600">What to send and what comes back</p></div><i class="ph ph-caret-down text-lg group-open:rotate-180"></i></summary>
    <div class="p-5 space-y-5 text-sm">
        <p>Every request carries <code class="font-mono">Authorization: Bearer</code> and the key. Up to 120 requests a minute. Lists come in pages: <code class="font-mono">?page=2&amp;per_page=100</code>.</p>
        <div class="overflow-x-auto"><table class="kade-table">
            <thead><tr><th>Request</th><th>What it does</th></tr></thead>
            <tbody>@foreach([
                'GET /me' => 'Shows whose key this is and what it may do',
                'GET /clients' => 'Borrowers. ?search= takes a number, a phone or a name',
                'POST /clients' => 'Adds a borrower: first_name, last_name, gender (Male or Female), phone',
                'GET /products' => 'Loan products',
                'GET /loans' => 'Loans. ?status=, ?client_no= and ?updated_since= narrow it',
                'GET /loans/{loan_no}' => 'One loan with its installments',
                'GET /loans/{loan_no}/payoff' => 'What clears the loan today, or on a later day with ?on=',
                'GET /loans/{loan_no}/payments' => 'Payments received',
                'POST /loans/{loan_no}/payments' => 'Records a payment: amount, method (Bank or Mobile_Money), reference, paid_on',
                'GET /savings' => 'Savings accounts. ?client_no= narrows it',
                'GET /savings/{account_no}' => 'One savings account with its balance',
                'GET /savings/{account_no}/transactions' => 'Money in and out of the account',
                'POST /savings/{account_no}/deposits' => 'Records a deposit: amount, method (Bank or Mobile_Money), reference',
                'GET /branches' => 'Branches',
                'POST /leads' => 'Adds somebody who wants a loan: first_name, last_name, phone. Also amount, tenor, purpose, product and branch (their codes)',
                'GET /policies' => 'Insurance companies only: policies. ?policy_no= or ?identifier=, such as a number plate',
            ] as $call => $about)<tr><td class="font-mono whitespace-nowrap">{{ $call }}</td><td class="min-w-60">{{ $about }}</td></tr>@endforeach</tbody>
        </table></div>
        <p>Every POST also needs an <code class="font-mono">Idempotency-Key</code> header, a new one for each new request. If the connection breaks, send the same request with the same key: it is done once and gets the same answer.</p>
        <pre class="bg-[#EDF0F9] rounded-xl p-4 overflow-x-auto font-mono text-xs">curl {{ url('/api/v1') }}/loans/LN-000001/payments \
  -H 'Authorization: Bearer fd_...' -H 'Idempotency-Key: 7f3c...' -H 'Content-Type: application/json' \
  -d '{"amount": 50000, "method": "Bank", "reference": "FT123"}'</pre>
        <p>Messages we send carry <code class="font-mono">X-FedhaDesk-Signature: t=&lt;time&gt;,v1=&lt;code&gt;</code>. The code is the HMAC-SHA256 of the time, a full stop and the body, made with the secret of the address. Answer with a 2xx status within 10 seconds, or the message is tried six more times over about a day and a half. The same message can arrive twice, so remember its <code class="font-mono">id</code>.</p>
    </div>
</details>

<x-modal id="key" icon="ph-key" title="Make a key"><form method="POST" action="{{ route('connections.keys.store') }}" class="space-y-4">@csrf
    <x-field label="What is it for" name="k_name" required><x-form.input id="k_name" name="name" maxlength="100" placeholder="e.g. Our website" required /></x-field>
    <fieldset class="space-y-2"><legend class="form-label">It may</legend>@foreach(ApiToken::ABILITIES as $ability => $about)<label class="flex items-center gap-2.5 text-sm"><input type="checkbox" name="permissions[]" value="{{ $ability }}" @checked($ability === 'read')> {{ $about['label'] }}</label>@endforeach</fieldset>
    <x-field label="Ends on" name="k_ends" hint="Blank keeps it until you stop it"><x-form.input type="date" id="k_ends" name="expires_on" min="{{ today()->addDay()->toDateString() }}" /></x-field>
    <div class="flex justify-end gap-3"><button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('key')">Cancel</button><button type="submit" class="kade-btn kade-btn-primary">Make the key</button></div></form></x-modal>
<x-modal id="address" icon="ph-broadcast" title="Add address"><form method="POST" action="{{ route('connections.addresses.store') }}" class="space-y-4">@csrf
    <x-field label="Address (https)" name="url" required><x-form.input type="url" id="url" name="url" value="{{ old('url') }}" placeholder="https://" required /></x-field>
    <fieldset class="grid sm:grid-cols-2 gap-2"><legend class="form-label">Tell it when</legend>@foreach(Webhooks::EVENTS as $event => $label)<label class="flex items-center gap-2.5 text-sm"><input type="checkbox" name="events[]" value="{{ $event }}" checked> {{ $label }}</label>@endforeach</fieldset>
    <div class="flex justify-end gap-3"><button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('address')">Cancel</button><button type="submit" class="kade-btn kade-btn-primary">Add address</button></div></form></x-modal>
@endsection
