@extends('layouts.app')

@section('title', 'Bring in Data - FedhaDesk')

@section('content')
@php
    $about = [
        'clients' => ['Clients', 'ph-users-three', 'Start here. Loans and savings find their owner by client number, phone or ID number.'],
        'loans' => ['Running loans', 'ph-money-wavy', 'One line for each loan still being paid, with what is left on it. A late loan keeps its old due date.'],
        'savings' => ['Savings balances', 'ph-piggy-bank', 'One line for each account, with the balance on the day you start.'],
        'groups' => ['Teams', 'ph-stack', 'One line for each team or group of borrowers.'],
        'group_members' => ['Members of teams', 'ph-users', 'After clients and teams: who belongs to which team.'],
        'guarantors' => ['Guarantors', 'ph-handshake', 'People who stand behind loans.'],
        'staff' => ['Staff', 'ph-identification-badge', 'Employees with their salary. Tax and social security are added for each of them.'],
        'accounts' => ['Accounts of the books', 'ph-tree-structure', 'Only accounts that are not in the chart yet.'],
        'journals' => ['Journals', 'ph-notebook', 'Lines with the same reference make one journal. They come in as drafts, and somebody posts them.'],
    ];
    $problems = session('problems', []);
@endphp
<x-page-head title="Bring in data" subtitle="Move clients, loans, savings, staff and books here from Excel or another system" />

@if($problems)
<section class="card mb-4">
    <div class="card-header"><h2 class="font-semibold text-red-700">{{ count($problems) }} {{ Str::plural('line', count($problems)) }} to correct. Nothing was saved.</h2></div>
    <div class="max-h-96 overflow-auto">
        <table class="kade-table">
            <thead><tr><th class="w-24">Line</th><th>What is wrong</th></tr></thead>
            <tbody>@foreach(array_slice($problems, 0, 100, true) as $line => $texts)<tr><td class="tabular-nums font-medium">{{ $line }}</td><td>{{ implode(' ', $texts) }}</td></tr>@endforeach</tbody>
        </table>
    </div>
    @if(count($problems) > 100)<p class="px-5 py-3 text-sm text-gray-600">The first 100 are shown.</p>@endif
</section>
@endif

<div class="grid lg:grid-cols-3 gap-4 items-start">
    <section class="card lg:col-span-2">
        <div class="card-header"><h2 class="font-semibold">Prepare the files</h2></div>
        <div class="divide-y divide-gray-100">
            @foreach($about as $type => [$name, $icon, $text])
                <div class="p-5">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0 flex-1"><h3 class="font-medium"><i class="ph {{ $icon }}"></i> {{ $loop->iteration }}. {{ $name }}</h3><p class="text-sm text-gray-600 mt-0.5">{{ $text }}</p></div>
                        <a href="{{ route('admin.import.template', $type) }}" class="kade-btn kade-btn-outline kade-btn-sm"><i class="ph ph-download-simple"></i> Template</a>
                    </div>
                    <p class="mt-3 flex flex-wrap gap-1.5 text-xs">
                        @foreach($columns[$type] as $column => $must)<span class="rounded-md px-2 py-1 bg-gray-100 {{ $must ? 'font-semibold text-gray-900' : 'text-gray-600' }}">{{ $column }}</span>@endforeach
                    </p>
                </div>
            @endforeach
        </div>
        <p class="px-5 py-4 text-sm text-gray-600 border-t border-gray-100">Columns in bold must be filled in. Dates are written like 2026-12-31. Delete the example line first.</p>
    </section>

    <section class="card">
        <div class="card-header"><h2 class="font-semibold">Send a file</h2></div>
        <form method="POST" action="{{ route('admin.import.store') }}" enctype="multipart/form-data" class="card-body space-y-4">
            @csrf
            <x-field label="What is in it" name="type" required :error="$errors->first('type')"><x-form.select id="type" name="type">@foreach($about as $type => [$name])<option value="{{ $type }}" @selected(old('type') === $type)>{{ $name }}</option>@endforeach</x-form.select></x-field>
            <x-field label="Balances as of" name="as_of" required :error="$errors->first('as_of')" hint="The day you start using FedhaDesk. The opening figures go to the books on this date."><x-form.input type="date" id="as_of" name="as_of" max="{{ today()->toDateString() }}" value="{{ old('as_of', today()->toDateString()) }}" required /></x-field>
            <x-field label="CSV file" name="file" required :error="$errors->first('file')" hint="At most {{ number_format($most) }} lines. The whole file is checked first, and it is saved only when every line is right."><x-form.input type="file" id="file" name="file" accept=".csv,.txt" required /></x-field>
            <button type="submit" class="kade-btn kade-btn-primary w-full"><i class="ph ph-upload-simple"></i> Check and save</button>
        </form>
    </section>
</div>
@endsection
