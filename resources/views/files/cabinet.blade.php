@extends('layouts.app')
@section('title', $cabinet->name.' - FedhaDesk')
@section('content')
@include('partials.module-tabs', ['module' => 'files'])
<x-page-head :title="$cabinet->name" :subtitle="($cabinet->about ? $cabinet->about.'. ' : '').($cabinet->isForAll() ? 'Opens for all staff' : 'Opens only for some').($cabinet->lock_code ? ', with a code' : '')" :backUrl="route('files.index')"><x-slot:actions>
    <a href="{{ route('files.register', ['cabinet' => $cabinet->id]) }}" data-look="pdf" data-look-url="{{ route('files.register', ['cabinet' => $cabinet->id]) }}" data-look-name="Register, {{ $cabinet->name }}" class="kade-btn kade-btn-outline"><i class="ph ph-file-pdf"></i> Register</a>
    @if($manages)<button type="button" class="kade-btn kade-btn-outline" onclick="openModal('lock')"><i class="ph {{ $cabinet->lock_code ? 'ph-lock-key' : 'ph-lock-key-open' }}"></i> Code</button><button type="button" class="kade-btn kade-btn-outline" onclick="openModal('cabinet')"><i class="ph ph-gear-six"></i> Cabinet</button>@endif
    <button type="button" class="kade-btn kade-btn-primary" onclick="openModal('newFile')"><i class="ph ph-file-plus"></i> Put a file in</button></x-slot:actions></x-page-head>
<x-stat-cards :cards="$cards" />
<div class="flex flex-wrap items-center gap-2 mb-4">
    <a href="{{ route('files.cabinet', $cabinet) }}" class="kade-chip {{ ! $folder && ! $loose ? 'active' : '' }}">All <b>{{ $many }}</b></a>
    @foreach($cabinet->folders as $one)<a href="{{ route('files.cabinet', [$cabinet, 'folder' => $one->id]) }}" class="kade-chip {{ $folder?->is($one) ? 'active' : '' }}"><i class="ph ph-folder-simple"></i> {{ $one->name }} <b>{{ $one->files_count }}</b></a>@endforeach
    @if($cabinet->folders->isNotEmpty() && $looseMany)<a href="{{ route('files.cabinet', [$cabinet, 'folder' => 0]) }}" class="kade-chip {{ $loose ? 'active' : '' }}">Without a folder <b>{{ $looseMany }}</b></a>@endif
    <button type="button" class="kade-btn kade-btn-outline kade-btn-sm" onclick="openModal('newFolder')"><i class="ph ph-folder-simple-plus"></i> New folder</button>
    @if($folder && $manages)<button type="button" class="kade-btn kade-btn-outline kade-btn-sm" onclick="openModal('folder')"><i class="ph ph-pencil-simple"></i> This folder</button>@endif</div>
@include('files._table')
@include('files._new')
<x-modal id="newFolder" icon="ph-folder-simple-plus" title="New folder" :subtitle="$cabinet->name"><form method="POST" action="{{ route('files.folders.store', $cabinet) }}" class="space-y-4">@csrf<x-field label="Name" name="folder_name" required><x-form.input id="folder_name" name="name" maxlength="80" placeholder="2027" required /></x-field>@include('vicoba._foot', ['id' => 'newFolder', 'label' => 'Make it'])</form></x-modal>
@if($manages)
@include('files._lock', ['holder' => $cabinet, 'kind' => 'cabinet', 'what' => 'this cabinet'])
<x-modal id="cabinet" icon="ph-archive" title="The cabinet" :subtitle="$cabinet->name"><form method="POST" action="{{ route('files.cabinets.update', $cabinet) }}" class="space-y-4">@csrf @method('PUT') @include('files._cabinet_form', ['of' => $cabinet]) @include('vicoba._foot', ['id' => 'cabinet', 'label' => 'Save'])</form>
    @if($many === 0)<form method="POST" action="{{ route('files.cabinets.destroy', $cabinet) }}" data-confirm="Remove the empty cabinet {{ $cabinet->name }}?" class="mt-4 pt-4 border-t border-gray-100">@csrf @method('DELETE')<button type="submit" class="kade-btn kade-btn-danger kade-btn-sm"><i class="ph ph-trash"></i> Remove this cabinet</button></form>@endif</x-modal>
@if($errors->any() && old('icon'))<script>document.addEventListener('DOMContentLoaded', () => openModal('cabinet'));</script>@endif
@if($folder)<x-modal id="folder" icon="ph-folder-simple" title="This folder" :subtitle="$folder->name"><form method="POST" action="{{ route('files.folders.update', $folder) }}" class="space-y-4">@csrf @method('PUT')<x-field label="Name" name="folder_new" required><x-form.input id="folder_new" name="name" maxlength="80" :value="$folder->name" required /></x-field>@include('vicoba._foot', ['id' => 'folder', 'label' => 'Save'])</form>
    <form method="POST" action="{{ route('files.folders.destroy', $folder) }}" data-confirm="Remove the folder {{ $folder->name }}? Its files stay in the cabinet." class="mt-4 pt-4 border-t border-gray-100">@csrf @method('DELETE')<button type="submit" class="kade-btn kade-btn-danger kade-btn-sm"><i class="ph ph-trash"></i> Remove the folder</button></form></x-modal>@endif
@endif
@endsection
