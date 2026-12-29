@extends('layouts.app')
@section('title', 'Letter templates - FedhaDesk')
@section('content')
<div class="ltr">@include('letters._side')
<section class="card ltr-main"><header class="ltr-head"><h1>Templates</h1><div class="flex flex-wrap gap-2">@if($examples->isNotEmpty())<form method="POST" action="{{ route('letters.examples') }}">@csrf<button type="submit" class="kade-btn kade-btn-outline kade-btn-sm">Add {{ $examples->count() }} examples</button></form>@endif <a href="{{ route('letters.templates.create') }}" class="kade-btn kade-btn-primary kade-btn-sm"><i class="ph ph-plus"></i> New template</a></div></header>
    @if($all->isEmpty())<x-empty icon="ph-stack" title="No templates yet" subtitle="Start with the examples, and change them to your own words." />
    @else<div class="ltr-shelf">@foreach($all as $one)<a href="{{ route('letters.templates.edit', $one) }}" class="ltr-card"><div class="ltr-thumb" aria-hidden="true"><i></i><b>{{ $one->subject }}</b><div>{!! strip_tags($one->words(), '<p><br><div><ul><ol><li><b><strong><i><em><u>') !!}</div></div>
        <p class="font-medium truncate">{{ $one->name }}</p><p class="text-xs text-gray-600">{{ ['client' => 'Client', 'loan' => 'Loan', 'anyone' => 'Anyone'][$one->about] }}{{ $one->signer ? ', signed by '.$one->signer->name : '' }}{{ $one->signs_itself ? ' at once' : '' }}</p>@unless($one->is_active)<span class="badge badge-gray">Not used</span>@endunless</a>@endforeach</div>@endif</section></div>
@endsection
