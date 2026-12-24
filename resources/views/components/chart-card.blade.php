@props(['title', 'total', 'caption' => 'Last 6 months', 'type' => 'bar', 'labels', 'values', 'color' => '#6E72A8', 'money' => true])
<section class="card p-5">
    <h2 class="font-semibold">{{ $title }}</h2>
    <p class="text-3xl font-medium tracking-tight mt-2">{{ $total }}</p>
    <p class="text-sm text-gray-500">{{ $caption }}</p>
    <x-chart class="h-52 mt-4" :title="$title.' per month'" :type="$type" :labels="$labels" :sets="[['values' => $values, 'color' => $color]]" :money="$money" />
</section>
