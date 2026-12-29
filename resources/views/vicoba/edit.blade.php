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
    <x-steps save="Save" stay filled>@include('vicoba._rules')</x-steps>
</form>
@endsection
