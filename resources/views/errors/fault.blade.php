{{-- Shown only to the platform owner during a support visit: what the office sees as "something went wrong". --}}
@extends('errors.page')

@section('title', 'This is the fault they see')
@section('message', $what)
@section('more')
    <p><strong>{{ class_basename($kind) }}</strong><br>{{ $where }}</p>
    <p>Code in the log: <strong>{{ \App\Support\ErrorAlert::reference() }}</strong></p>
@endsection
