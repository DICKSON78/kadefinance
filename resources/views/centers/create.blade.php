@extends('layouts.app')

@section('title', 'New Center - KADEFinance')

@section('content')
<div class="page-header">
    <div class="page-header-left">
        <div class="page-header-icon">
            <i class="fas fa-building"></i>
        </div>
        <div>
            <h1>New Center</h1>
            <p class="subtitle">Create a new collection center</p>
        </div>
    </div>
    <a href="{{ route('centers.index') }}" class="kade-btn kade-btn-outline">
        <i class="fas fa-arrow-left"></i>
        <span>Back</span>
    </a>
</div>

<div class="card max-w-3xl">
    <form method="POST" action="{{ route('centers.store') }}" class="card-body">
        @csrf
        @include('centers._form', ['center' => $center])
        <div class="flex items-center gap-2 pt-2">
            <button type="submit" class="kade-btn kade-btn-primary">
                <i class="fas fa-save"></i> Save Center
            </button>
            <a href="{{ route('centers.index') }}" class="kade-btn kade-btn-outline">Cancel</a>
        </div>
    </form>
</div>
@endsection