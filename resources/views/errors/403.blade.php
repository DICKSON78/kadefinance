@extends('errors.page')

@section('title', 'You cannot open this')
@section('message', in_array($exception->getMessage(), ['', 'This action is unauthorized.', 'Forbidden'], true) ? 'Your role does not include this page or action. Ask your director if you need it.' : $exception->getMessage())
