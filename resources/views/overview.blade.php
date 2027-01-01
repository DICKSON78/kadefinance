@extends('layouts.app')
@section('title', $app['name'].' - FedhaDesk')
@section('content')
<x-dashboard :title="$app['name']" subtitle="Overview">
    <x-slot:figures>@foreach($figures as $figure)<x-stat-card :icon="$figure['icon']" :label="$figure['label']" :value="$figure['value']" :hint2="$figure['hint']" :href="$figure['href']" />@endforeach</x-slot:figures>
    <div class="grid {{ count($charts) > 1 ? 'lg:grid-cols-2' : '' }} gap-4">@foreach($charts as $chart)<x-chart-card :title="$chart['title']" :total="$chart['total']" :caption="$chart['caption']" :type="$chart['type']" :labels="$chart['labels']" :values="$chart['values']" :color="$chart['color']" :money="$chart['money']" />@endforeach</div>
    @if($table)
    <section class="card"><div class="card-header"><h2 class="font-semibold">{{ $table['title'] }}</h2>@if($table['href'])<a href="{{ $table['href'] }}" class="text-sm font-medium text-[#4E5186] hover:underline">View all</a>@endif</div>
        <div class="overflow-x-auto"><table class="kade-table"><thead><tr>@foreach($table['heads'] as $head)<th @class(['text-right' => $head[0] === '>'])>{{ ltrim($head, '>') }}</th>@endforeach</tr></thead><tbody>
            @forelse($table['rows'] as $row)<tr>@foreach($row as $cell)<td @class(['text-right tabular-nums' => $table['heads'][$loop->index][0] === '>'])>@if($cell instanceof \Illuminate\Database\Eloquent\Model)<x-person :of="$cell" />@else{{ $cell }}@endif</td>@endforeach</tr>
            @empty<tr><td colspan="{{ count($table['heads']) }}" class="text-center py-8 text-gray-600">Nothing yet.</td></tr>@endforelse
        </tbody></table></div></section>
    @endif
    <x-slot:rail><x-start-card :items="$start" /><x-rail-counts :title="$counts[0]" :rows="$counts[1]" /></x-slot:rail>
</x-dashboard>
@endsection
