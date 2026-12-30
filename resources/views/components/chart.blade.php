@props(['title', 'type' => 'bar', 'labels', 'sets', 'money' => true, 'unit' => null])
{{-- sets: rows of values, color (one, or one per bar), and optionally label and dashed. --}}
<div {{ $attributes->merge(['class' => 'relative']) }}><canvas role="img" aria-label="{{ $title }}" data-chart="{{ json_encode(['type' => $type, 'labels' => collect($labels)->values(), 'sets' => collect($sets)->map(fn ($set) => ['values' => collect($set['values'])->values()] + $set)->values(), 'unit' => $unit ?? ($money ? 'money' : null)]) }}"></canvas></div>
@once
    @push('scripts')
        <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js" integrity="sha384-9nhczxUqK87bcKHh20fSQcTGD4qq5GhayNYSYWqwBkINBhOfQLg/P5HG5lF1urn4" crossorigin="anonymous"></script>
        <script>
            Chart.defaults.font.family = 'Poppins, sans-serif';
            Chart.defaults.color = '#5C6478';

            document.querySelectorAll('[data-chart]').forEach(canvas => {
                const { type, labels, sets, unit } = JSON.parse(canvas.dataset.chart);
                const money = unit === 'money';
                const short = v => Math.abs(v) >= 1e6 ? (v / 1e6) + 'M' : Math.abs(v) >= 1e3 ? (v / 1e3) + 'K' : v;
                const many = labels.length > 12;
                const look = ({ color, dashed }) => type === 'line'
                    ? { borderColor: color, borderWidth: 2, borderDash: dashed ? [5, 5] : [], pointBackgroundColor: '#fff', pointBorderColor: color, pointBorderWidth: 2, pointRadius: many ? 0 : 4, pointHoverRadius: 5 }
                    : { backgroundColor: color, borderRadius: 4, maxBarThickness: 36 };

                new Chart(canvas, {
                    type,
                    data: { labels, datasets: sets.map(set => ({ label: set.label, data: set.values, ...look(set) })) },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        interaction: { mode: 'index', intersect: false },
                        plugins: {
                            legend: { display: sets.length > 1, position: 'top', align: 'start', labels: { boxWidth: 10, boxHeight: 10, usePointStyle: true } },
                            tooltip: { callbacks: { label: c => (c.dataset.label ? c.dataset.label + ': ' : '') + (money ? 'TZS ' : '') + c.parsed.y.toLocaleString() + (unit === 'percent' ? '%' : '') } },
                        },
                        scales: {
                            y: { beginAtZero: true, border: { display: false }, grid: { color: '#EDF0F9' }, ticks: { callback: v => v % 1 ? '' : short(v) + (unit === 'percent' ? '%' : ''), maxTicksLimit: 5, ...(money ? {} : { precision: 0 }) } },
                            x: { border: { display: false }, grid: { display: false }, ticks: { maxRotation: 0, autoSkip: true, maxTicksLimit: 12 } },
                        },
                    },
                });
            });
        </script>
    @endpush
@endonce
