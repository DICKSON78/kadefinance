@extends('layouts.app')

@section('title', 'New group - FedhaDesk')

@section('content')
<x-page-head title="New group" subtitle="The usual rules are filled in; change what your group does differently" :backUrl="route('vicoba.groups')" />
<form method="POST" action="{{ route('vicoba.store') }}">
    @csrf
    <x-steps save="Start the group">@include('vicoba._rules')</x-steps>
</form>
@endsection
