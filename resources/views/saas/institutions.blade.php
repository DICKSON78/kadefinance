@extends('layouts.app')

@section('title', 'Institutions')

@section('content')
<div class="space-y-6">
    <x-page-head icon="ph-bank" icon-tone="gold" title="Institutions" subtitle="All tenant institutions, plans and usage">
        <x-slot:actions>
            <form method="GET" action="{{ route('saas.institutions') }}" class="flex items-center gap-2">
                <x-form.input type="text" name="q" value="{{ request('q') }}" placeholder="Search name / code..."
                    style="width:240px;"/>
                <button type="submit" class="kade-btn kade-btn-primary"><i class="ph ph-magnifying-glass"></i> Search</button>
            </form>
        </x-slot:actions>
    </x-page-head>

    <x-stat-cards :cards="$cards" />

    <div class="card">
        <div class="card-body p-0">
            <table class="kade-table">
                <thead>
                    <tr>
                        <th>Institution</th>
                        <th>Code</th>
                        <th>Contact</th>
                        <th>Plan</th>
                        <th>Subscription</th>
                        <th>Clients</th>
                        <th>Loans</th>
                        <th>Users</th>
                        <th>Status</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($institutions as $institution)
                        <tr>
                            <td class="font-medium">{{ $institution->name }}</td>
                            <td><span class="badge badge-blue">{{ $institution->code }}</span></td>
                            <td>
                                <p class="text-sm">{{ $institution->email ?? '-' }}</p>
                                <p class="text-xs text-gray-500">{{ $institution->phone ?? '' }}</p>
                            </td>
                            <td>{{ $institution->subscription?->plan?->name ?? 'Trial' }}</td>
                            <td>
                                @php $sub = $institution->subscription; @endphp
                                @if(!$sub)
                                    <span class="badge badge-gray">None</span>
                                @else
                                    <span class="badge {{ $sub->status === 'Active' ? 'bg-green-100 text-green-800' : ($sub->status === 'Trial' ? 'bg-blue-100 text-blue-800' : 'bg-red-100 text-red-800') }}">
                                        {{ $sub->status }}
                                    </span>
                                    @if($sub->trial_ends_at)
                                        <p class="text-xs text-gray-500 mt-0.5">trial till {{ $sub->trial_ends_at->format('d M Y') }}</p>
                                    @endif
                                @endif
                            </td>
                            <td>{{ number_format($institution->client_count) }}</td>
                            <td>{{ number_format($institution->loan_count) }}</td>
                            <td>{{ number_format($institution->user_count) }}</td>
                            <td>
                                @if($institution->is_active)
                                    <span class="badge bg-green-100 text-green-800">Active</span>
                                @else
                                    <span class="badge bg-red-100 text-red-800">Inactive</span>
                                @endif
                            </td>
                            <td class="text-right">
                                <a href="{{ route('saas.institution.show', $institution) }}" class="text-sm text-[#4E5186] hover:underline">Monitor</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="text-center text-gray-500 py-8">No institutions found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection