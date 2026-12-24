@extends('errors.page')

@section('title', 'This page was open too long')
@section('message', 'For your safety the form expired, and nothing was saved. Open the page again and send it once more.')
@section('actions')
    <a href="{{ url()->previous('/home') }}">Open the page again</a>
@endsection
