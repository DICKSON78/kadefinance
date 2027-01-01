@extends('layouts.app')
@section('title', $meeting->title.' - FedhaDesk')
@section('content')
@include('meetings._room', ['links' => ['enter' => route('meet.enter', $meeting, false), 'pulse' => route('meet.pulse', $meeting, false), 'leave' => route('meet.leave', $meeting, false), 'out' => route('meet.show', $meeting, false), 'notes' => route('meet.minutes', $meeting, false), 'promise' => route('meet.promise', $meeting, false), 'writer' => route('meet.writer', [$meeting, 0], false), 'back' => route('meet.show', $meeting), 'home' => route('meet.index'), 'link' => route('meet.show', $meeting), 'whatsapp' => $shareAll]])
@endsection
