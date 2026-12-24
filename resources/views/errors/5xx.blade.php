@extends('errors.page')

@section('title', 'Something went wrong on our side')
@section('message', 'It is not your fault. Check whether your last action was saved before you repeat it.')
@section('more')
    <p>If you contact support, give this code: <strong>{{ \App\Support\ErrorAlert::reference() }}</strong></p>
@endsection
