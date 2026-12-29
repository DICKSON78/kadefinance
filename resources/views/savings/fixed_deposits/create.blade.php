@extends('layouts.app')

@section('title', 'Open fixed deposit - FedhaDesk')

@section('content')
<x-page-head title="Open fixed deposit" subtitle="An amount left for a set time"><x-slot:actions><a href="{{ route('savings.fixed_deposits') }}" class="kade-btn kade-btn-outline"><i class="ph ph-arrow-left"></i> Back</a></x-slot:actions></x-page-head>
@include('savings._deposit_form', ['kind' => 'fixed'])
@endsection
