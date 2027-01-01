@extends('layouts.app')
@section('title', 'All files - FedhaDesk')
@section('content')
@include('partials.module-tabs', ['module' => 'files'])
<x-page-head title="All files" subtitle="From every cabinet you may open"><x-slot:actions>
    @php $paper = route('files.register', array_filter(['kind' => $kind])); @endphp<a href="{{ $paper }}" data-look="pdf" data-look-url="{{ $paper }}" data-look-name="Register of files" class="kade-btn kade-btn-outline"><i class="ph ph-file-pdf"></i> Register</a>
    <button type="button" class="kade-btn kade-btn-primary" onclick="openModal('newFile')"><i class="ph ph-file-plus"></i> Put a file in</button></x-slot:actions></x-page-head>
<div class="flex flex-wrap gap-2 mb-4"><a href="{{ route('files.all') }}" class="kade-chip {{ $kind === '' ? 'active' : '' }}">All <b>{{ $kinds->sum() }}</b></a>@foreach(\App\Models\OfficeFile::KINDS as $key => [$name, $icon])@if($kinds[$key] ?? 0)<a href="{{ route('files.all', ['kind' => $key]) }}" class="kade-chip {{ $kind === $key ? 'active' : '' }}"><i class="ph {{ $icon }}"></i> {{ $name }} <b>{{ $kinds[$key] }}</b></a>@endif @endforeach</div>
@include('files._table')
@include('files._new', ['cabinet' => null, 'kindNow' => $kind ?: null])
@endsection
