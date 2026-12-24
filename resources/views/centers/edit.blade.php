@extends('layouts.app')

@section('title', 'Edit Center - KADEFinance')

@section('content')
<div class="page-header">
    <div class="page-header-left">
        <div class="page-header-icon">
            <i class="ph ph-buildings"></i>
        </div>
        <div>
            <h1>Edit Center</h1>
            <p class="subtitle">{{ $center->name }}</p>
        </div>
    </div>
    <a href="{{ route('centers.index') }}" class="kade-btn kade-btn-outline">
        <i class="ph ph-arrow-left"></i>
        <span>Back</span>
    </a>
</div>

<div class="card max-w-3xl">
    <form method="POST" action="{{ route('centers.update', $center) }}" class="card-body">
        @csrf
        @method('PUT')
        @include('centers._form', ['center' => $center])
        <div class="flex items-center gap-2 pt-2">
            <button type="submit" class="kade-btn kade-btn-primary">
                <i class="ph ph-floppy-disk"></i> Update Center
            </button>
            <a href="{{ route('centers.show', $center) }}" class="kade-btn kade-btn-outline">Cancel</a>
        </div>
    </form>
</div>
@endsection