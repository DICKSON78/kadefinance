@props(['state'])
@if($state)
    <span class="badge badge-{{ ['kept' => 'green', 'broken' => 'red', 'waiting' => 'amber'][$state] }}">{{ ['kept' => 'Promise kept', 'broken' => 'Promise broken', 'waiting' => 'Waiting'][$state] }}</span>
@endif
