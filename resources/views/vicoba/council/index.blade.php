@extends('layouts.app')

@section('title', 'Council loans - FedhaDesk')

@section('content')
@php
    use App\Support\Money;
    $colors = ['ready' => 'green', 'incomplete' => 'amber', 'not_yet' => 'red'];
    $categories = config('council_loans.categories');
    $total = $assessments->count();
    $ready = $counts['ready'] ?? 0;
@endphp
@include('partials.module-tabs', ['module' => 'vicoba', 'vicobaGroup' => null])

<x-dashboard title="Council loans" subtitle="Which groups can apply for the interest-free council loans.">
    <x-slot:actions>
        <button type="button" class="kade-btn kade-btn-outline" onclick="openModal('limitsModal')"><i class="ph ph-sliders-horizontal"></i> Limits</button>
        <a href="{{ route('vicoba.council.index', ['view' => 'csv']) }}" class="kade-btn kade-btn-primary"><i class="ph ph-download-simple"></i> Export list</a>
    </x-slot:actions>

    <x-slot:figures>
        <x-stat-card icon="ph-list-checks" label="Checked" :value="number_format($total)" hint2="Active savings groups" />
        <x-stat-card icon="ph-seal-check" label="Ready" :value="number_format($ready)" hint2="All requirements met" />
        <x-stat-card icon="ph-question" label="Incomplete" :value="number_format($counts['incomplete'] ?? 0)" hint2="Details missing" />
        <x-stat-card icon="ph-x-circle" label="Not yet" :value="number_format($counts['not_yet'] ?? 0)" hint2="Requirement not met" />
    </x-slot:figures>

    <section class="card">
        <div class="card-header"><h2 class="font-semibold">Groups, readiest first</h2></div>
        <div class="overflow-x-auto [&_td]:whitespace-nowrap">
            <table class="kade-table kade-table-dense">
                <thead>
                    <tr>
                        <th>Group</th>
                        <th>Category</th>
                        <th>Status</th>
                        <th class="text-right">Met</th>
                        <th class="text-right">Good results</th>
                        <th class="text-right">Saves a month</th>
                        <th class="text-right">Wants</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($assessments as $row)
                        <tr>
                            <td><a href="{{ route('vicoba.council.show', $row['group']) }}" class="font-semibold text-[#4E5186] hover:underline">{{ $row['group']->name }}</a></td>
                            <td>{{ $row['category'] ?? 'Not chosen' }}</td>
                            <td><span class="badge badge-{{ $colors[$row['status']] }}">{{ $statuses[$row['status']] }}</span></td>
                            <td class="text-right tabular-nums">{{ $row['met'] }} of {{ count($row['requirements']) }}</td>
                            <td class="text-right tabular-nums">{{ $row['measured'] ? $row['strong'].' of '.$row['measured'] : '—' }}</td>
                            <td class="text-right tabular-nums">{{ number_format($row['savings']['monthly']) }}</td>
                            <td class="text-right tabular-nums">{{ $row['savings']['requested'] ? number_format($row['savings']['requested']) : '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center py-8 text-gray-500">No savings groups yet. <a href="{{ route('vicoba.index') }}" class="text-[#4E5186] underline">Start one</a>.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <x-slot:rail>
        <x-donut-card title="Ready to apply" :percent="$total ? (int) round($ready / $total * 100) : null" color="#6BA8D1" :caption="$total ? 'of the groups meet every requirement' : 'No groups to check yet'" />
        <x-rail-counts title="Groups by category" :rows="collect($categories)->map(fn ($category) => [$category['label'], number_format($assessments->where('category', $category['label'])->count())])->values()->push(['Not chosen', number_format($assessments->whereNull('category')->count())])" />
        <section class="card p-4">
            <h2 class="font-semibold mb-2">How councils share it</h2>
            <p class="text-sm text-gray-600">By law a council sets aside 10% of its own revenue, without interest: 40% for women, 40% for youth and 20% for persons with disabilities.</p>
            <a href="{{ config('council_loans.sources.act.url') }}" target="_blank" rel="noopener" class="text-sm text-[#4E5186] underline mt-2 inline-block">{{ config('council_loans.sources.act.label') }}</a>
        </section>
    </x-slot:rail>
</x-dashboard>

<x-modal id="limitsModal" title="Limits your council uses">
    <form method="POST" action="{{ route('vicoba.council.limits') }}" class="space-y-4">
        @csrf
        <x-field label="Fewest members in a group" name="min_members" hint="Five for women and for youth. Two are enough for persons with disabilities, and one of them may also borrow alone.">
            <x-form.input type="number" id="min_members" name="min_members" min="1" max="200" required value="{{ old('min_members', $limits['min_members']) }}" />
        </x-field>
        <x-field label="Oldest age for the youth category" name="youth_max_age" hint="It was 35 before the regulations changed; councils now accept youth of 18 to 45.">
            <x-form.input type="number" id="youth_max_age" name="youth_max_age" min="19" max="60" required value="{{ old('youth_max_age', $limits['youth_max_age']) }}" />
        </x-field>
        <button type="submit" class="kade-btn kade-btn-primary">Save limits</button>
    </form>
</x-modal>
@endsection
