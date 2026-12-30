@extends('layouts.app')

@section('title', 'Leaders - FedhaDesk')

@section('content')
@include('partials.module-tabs', ['module' => 'vicoba', 'vicobaGroup' => null])
<x-page-head title="Leaders" subtitle="Who holds a post, and until when">
    <x-slot:actions>@include('vicoba._picker')<button type="button" class="kade-btn kade-btn-primary" onclick="openModal('appoint')"><i class="ph ph-crown-simple"></i> Give a post</button></x-slot:actions>
</x-page-head>

@if($groups->isEmpty()) @include('vicoba._none') @else
<x-stat-cards :cards="$cards" />
@if($chosen)
<div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    @foreach(['Chairperson', 'Secretary', 'Treasurer', 'Internal controller'] as $role)
        @php $holder = $now->firstWhere('role', $role); @endphp
        <section class="card p-4"><p class="text-sm text-gray-600">{{ $role }}</p><div class="flex items-center gap-3 mt-2">@if($holder)<x-avatar :name="$holder->member->name" />@endif<div class="min-w-0"><p class="font-semibold">{{ $holder?->member?->name ?? 'Nobody yet' }}</p>@if($holder)<p class="text-sm text-gray-500">{{ $holder->member->client?->phone }}</p>@endif</div></div></section>
    @endforeach
</div>
@endif
<section class="card mb-4"><div class="card-header"><h2 class="font-semibold">In a post now</h2></div><div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table">
    <thead><tr><th>Member</th>@unless($chosen)<th>Group</th>@endunless<th>Post</th><th>Since</th><th>Term ends</th><th></th></tr></thead>
    <tbody>
        @forelse($now as $term)
            @php $ends = $term->started_on->copy()->addMonths((int) $term->group->config['leader_months']); @endphp
            <tr><td class="font-medium">{{ $term->member->name }}</td>@unless($chosen)<td>{{ $term->group->name }}</td>@endunless<td>{{ $term->role }}</td><td>{{ $term->started_on->format('d M Y') }}</td>
                <td>{{ $ends->format('d M Y') }} @if($ends->isPast())<span class="badge badge-amber">Election due</span>@endif</td>
                <td class="text-right"><form method="POST" action="{{ route('vicoba.leaders.appoint') }}" data-confirm="Take the post of {{ $term->role }} from {{ $term->member->name }}?">@csrf<input type="hidden" name="member_id" value="{{ $term->member_id }}"><input type="hidden" name="role" value="Member"><input type="hidden" name="day" value="{{ today()->toDateString() }}"><button type="submit" class="kade-btn kade-btn-outline kade-btn-xs"><i class="ph ph-flag-checkered"></i> End the term</button></form></td></tr>
        @empty
            <tr><td colspan="6"><x-empty icon="ph-crown-simple" title="No leaders yet" subtitle="Record who the members elected." /></td></tr>
        @endforelse
    </tbody>
</table></div></section>
@if($before->isNotEmpty())
<section class="card"><div class="card-header"><h2 class="font-semibold">Before</h2></div><div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table"><thead><tr><th>Member</th>@unless($chosen)<th>Group</th>@endunless<th>Post</th><th>From</th><th>To</th></tr></thead>
    <tbody>@foreach($before as $term)<tr><td>{{ $term->member?->name }}</td>@unless($chosen)<td>{{ $term->group->name }}</td>@endunless<td>{{ $term->role }}</td><td>{{ $term->started_on->format('d M Y') }}</td><td>{{ $term->ended_on->format('d M Y') }}</td></tr>@endforeach</tbody></table></div></section>
@endif

<x-modal id="appoint" icon="ph-crown-simple" title="Give a post" subtitle="The one who held it before steps down"><form method="POST" action="{{ route('vicoba.leaders.appoint') }}" class="space-y-4">@csrf
    <x-field label="Member" name="member_id" required><x-form.select name="member_id" required>@include('vicoba._people', ['people' => $members])</x-form.select></x-field>
    <div class="grid sm:grid-cols-2 gap-4"><x-field label="Post" name="role" required><x-form.select name="role" required>@foreach(\App\Models\VicobaTerm::ROLES as $role)<option @selected(old('role') === $role)>{{ $role }}</option>@endforeach</x-form.select></x-field>
    <x-field label="Since" name="day" required><x-form.input type="date" name="day" :value="old('day', today()->toDateString())" max="{{ today()->toDateString() }}" required /></x-field></div>
    @include('vicoba._foot', ['id' => 'appoint', 'label' => 'Give the post'])</form></x-modal>
@endif
@endsection
