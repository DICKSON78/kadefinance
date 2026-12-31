@extends('layouts.app')
@section('title', 'Statement of '.$client->full_name.' - FedhaDesk')
@section('content')
@php $dates = $period->query(); @endphp
<x-page-head :title="'Statement of '.e($client->full_name)" :subtitle="e($client->client_no)" back="1" :backUrl="route('clients.show', $client)"><x-slot:actions>
    @if($client->email)<form method="POST" action="{{ route('clients.statement.email', $client) }}" data-confirm="Send this statement to {{ $client->email }}?">@csrf<input type="hidden" name="from" value="{{ $dates['from'] }}"><input type="hidden" name="to" value="{{ $dates['to'] }}"><button class="kade-btn kade-btn-outline"><i class="ph ph-envelope-simple"></i> Send by email</button></form>@endif
    <a href="{{ route('clients.statement', ['client' => $client, 'pdf' => 1] + $dates) }}" data-look="pdf" data-look-url="{{ route('clients.statement', ['client' => $client, 'pdf' => 1] + $dates) }}" data-look-name="Statement of {{ $client->name }}" class="kade-btn kade-btn-primary"><i class="ph ph-file-pdf"></i> Download</a>
</x-slot:actions></x-page-head>
<x-period-filter :period="$period" route="clients.statement" :params="['client' => $client->id]" />
<section class="card p-5 overflow-x-auto text-sm client-statement">@include('clients._statement')</section>
@endsection
