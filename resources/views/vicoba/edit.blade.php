@extends('layouts.app')

@section('title', 'Settings · ' . $group->name . ' - FedhaDesk')

@section('content')
@include('partials.module-tabs', ['module' => 'vicoba', 'vicobaGroup' => $group])

<x-page-head title="Group Settings" :subtitle="$group->code.', '.$group->name" :backUrl="route('vicoba.show', $group)">
    <x-slot:actions>
        @unless($group->vicobaMembers()->exists())<a href="{{ route('vicoba.members.add', $group) }}" class="kade-btn kade-btn-primary"><i class="ph ph-user-plus"></i> Add members</a>@endunless
    </x-slot:actions>
</x-page-head>
<form method="POST" action="{{ route('vicoba.update', $group->id) }}">
    @csrf @method('PUT')
    @can('vicoba.decide')<x-steps save="Save" stay filled>@include('vicoba._rules')</x-steps>@else<fieldset disabled class="space-y-4"><p class="notice notice-info">A director changes the rules of a group.</p>@include('vicoba._rules')</fieldset>@endcan
</form>
@if($group->isRunning())<p class="text-sm text-gray-600 mt-3">Members already put money in under these rules. A change about money waits for a second person when there is one, and everybody can see it below.</p>@endif
<section class="card mt-4"><div class="card-header"><h2 class="font-semibold">Changes of the rules</h2></div><div class="overflow-x-auto"><table class="kade-table"><thead><tr><th>Date</th><th>What changed</th><th>Cycle</th><th>By</th><th>Agreed by</th></tr></thead><tbody>
    @forelse($changes as $change)<tr><td class="whitespace-nowrap">{{ $change->created_at->format('d M Y') }}</td><td>@foreach($change->changes as $key => $one)<span class="block">{{ \App\Support\VicobaRules::LABELS[$key] ?? $key }}: {{ \App\Support\VicobaRules::say($key, $one['from']) }} <i class="ph ph-arrow-right text-gray-400"></i> <b>{{ \App\Support\VicobaRules::say($key, $one['to']) }}</b></span>@endforeach</td><td>{{ $change->cycle_number }}</td><td>{{ $change->author?->name }}</td><td>{{ $change->checker?->name ?? 'Nobody else' }}</td></tr>
    @empty<tr><td colspan="5"><x-empty icon="ph-scroll" title="The rules have not changed" /></td></tr>@endforelse</tbody></table></div></section>
@endsection
