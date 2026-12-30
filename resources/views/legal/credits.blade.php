@extends('layouts.public')

@section('title', 'Photo credits - FedhaDesk')
@section('heading', 'Photo credits')
@section('meta', 'The people whose pictures are on our website')

@section('content')
<p>These photos are from Wikimedia Commons. We made them smaller, cropped most of them and laid a tint over some.
   The people in them are not clients of FedhaDesk, and neither they nor the photographers speak for us.</p>
<ul>
    @foreach(config('pictures') as $picture)
        <li><a href="{{ $picture['source'] }}" target="_blank" rel="noopener">{{ $picture['title'] }}</a> by {{ $picture['by'] }},
            <a href="{{ $picture['terms'] }}" target="_blank" rel="noopener license">{{ $picture['licence'] }}</a></li>
    @endforeach
</ul>

<h2>Film</h2>
<p>The three scenes at the top of the website are from <a href="https://mixkit.co/license/" target="_blank" rel="noopener">Mixkit</a>: a road in Mali, fishermen at sea and an African village.</p>

<h2>Screens</h2>
<p>The pictures of FedhaDesk show a sample institution. Its clients and figures are made up.</p>
@endsection
