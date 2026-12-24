<div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table">
    <thead><tr><th>Type</th><th>From</th><th>To</th><th class="text-right">Days</th><th>Status</th><th></th></tr></thead>
    <tbody>@forelse($leaves as $leave)
        <tr><td class="font-medium">{{ $leave->leave_type }}</td><td>{{ $leave->leave_from->format('d M Y') }}</td><td>{{ $leave->leave_to->format('d M Y') }}</td><td class="text-right tabular-nums">{{ $leave->total_days }}</td><td><span class="badge badge-{{ ['Pending' => 'amber', 'Approved' => 'green', 'Rejected' => 'red'][$leave->status] ?? 'gray' }}">{{ $leave->status }}</span></td><td><div class="flex justify-end gap-1.5"><x-record-actions kind="leave" :record="$leave" /></div></td></tr>
    @empty<tr><td colspan="6" class="text-center py-8 text-gray-600">No leave yet.</td></tr>@endforelse</tbody>
</table></div>
