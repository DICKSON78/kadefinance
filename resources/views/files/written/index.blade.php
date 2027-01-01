@extends('layouts.app')
@section('title', 'Written papers - FedhaDesk')
@section('content')
@include('partials.module-tabs', ['module' => 'files'])
<x-page-head title="Write" subtitle="Letters, memos, contracts and reports, written here and turned into PDF or Word"><x-slot:actions><button type="button" class="kade-btn kade-btn-outline" onclick="openModal('openWord')"><i class="ph ph-file-doc"></i> Open a Word file</button><button type="button" class="kade-btn kade-btn-primary" onclick="openModal('newPaper')"><i class="ph ph-file-plus"></i> New paper</button></x-slot:actions></x-page-head>
<x-stat-cards :cards="$cards" />
<div class="flex flex-wrap gap-2 mb-4">@foreach(['mine' => 'Written by me', 'shared' => 'Shared with me', 'decided' => 'Signed or refused'] as $key => $name)<a href="{{ route('files.written', ['show' => $key]) }}" class="kade-chip {{ $show === $key ? 'active' : '' }}">{{ $name }}</a>@endforeach</div>
@include('files.written._rows', ['isRequest' => false, 'emptyIcon' => 'ph-file-text', 'emptyTitle' => ['mine' => 'You have written nothing yet', 'shared' => 'Nobody shared a paper with you', 'decided' => 'Nothing was decided yet'][$show], 'emptyText' => $show === 'mine' ? 'Press “New paper”, or open a Word file that you have.' : 'Papers of others show here once they let you read or sign them.'])
@include('files.written._start')
@endsection
