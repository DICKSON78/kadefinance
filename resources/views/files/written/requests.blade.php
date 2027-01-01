@extends('layouts.app')
@section('title', 'Requests - FedhaDesk')
@section('content')
@include('partials.module-tabs', ['module' => 'files'])
<x-page-head title="Requests" subtitle="What one department asks of another, with every stage and signature to be seen"><x-slot:actions>@if($hasDepartments)<button type="button" class="kade-btn kade-btn-primary" onclick="openModal('newPaper')"><i class="ph ph-hand-arrow-up"></i> New request</button>@elsecan('files.manage')<a href="{{ route('files.departments') }}" class="kade-btn kade-btn-primary"><i class="ph ph-tree-structure"></i> Make the departments first</a>@endif</x-slot:actions></x-page-head>
<x-stat-cards :cards="$cards" />
<div class="flex flex-wrap gap-2 mb-4">@foreach(['sign' => 'To sign', 'mine' => 'Mine', 'department' => 'Asked of my department', 'all' => 'All I may see'] as $key => $name)<a href="{{ route('files.requests', ['show' => $key]) }}" class="kade-chip {{ $show === $key ? 'active' : '' }}">{{ $name }}@if($key === 'sign' && $waiting) <b>{{ $waiting }}</b>@endif</a>@endforeach</div>
@include('files.written._rows', ['isRequest' => true, 'emptyIcon' => 'ph-hand-arrow-up', 'emptyTitle' => ['sign' => 'Nothing waits for your signature', 'mine' => 'You have asked for nothing yet', 'department' => 'Nothing is asked of your department', 'all' => 'No request yet'][$show], 'emptyText' => $hasDepartments ? 'Press “New request” to ask another department for something.' : 'A director first makes the departments and chooses who heads each.'])
@include('files.written._start', ['onlyRequests' => true])
@endsection
