@php $standing = $claim->standing(); @endphp
<span class="badge badge-{{ ['Pending' => 'amber', 'Paid' => 'green', 'Rejected' => 'red', 'Reversed' => 'gray'][$standing] }}">{{ ['Pending' => 'Waiting', 'Paid' => 'Paid back'][$standing] ?? $standing }}</span>@if($claim->decision_note)<span class="block text-xs text-gray-600">{{ $claim->decision_note }}</span>@endif
