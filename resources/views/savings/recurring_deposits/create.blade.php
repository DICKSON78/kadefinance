@extends('layouts.app')

@section('title', 'Open recurring deposit - FedhaDesk')

@section('content')
<x-page-head title="Open recurring deposit" subtitle="The same amount paid in again and again"><x-slot:actions><a href="{{ route('savings.recurring_deposits') }}" class="kade-btn kade-btn-outline"><i class="ph ph-arrow-left"></i> Back</a></x-slot:actions></x-page-head>
@include('savings._deposit_form', ['kind' => 'recurring'])
@endsection
