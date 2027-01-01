@php [$label, $tone] = $meeting->wasMissed() ? ['Not held', 'gray'] : ['Planned' => ['Planned', 'blue'], 'Live' => ['Running now', 'green'], 'Ended' => ['Held', 'gray'], 'Cancelled' => ['Cancelled', 'red']][$meeting->status]; @endphp
<span class="badge badge-{{ $tone }}">{{ $label }}</span>
