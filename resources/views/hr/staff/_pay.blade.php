<div class="grid md:grid-cols-2 gap-4 items-start">
    <x-section icon="ph-trend-up" title="Salary over time">
        <div class="divide-y divide-gray-100">
            @forelse($employee->pays as $pay)
                <div class="flex items-center justify-between gap-3 py-3 text-sm">
                    <div class="min-w-0"><p class="font-semibold tabular-nums">TZS {{ number_format($pay->basic_salary) }}</p><p class="text-gray-600">From {{ $pay->effective_from->format('d M Y') }}{{ $pay->reason ? ', '.$pay->reason : '' }}{{ $pay->author ? ' ('.$pay->author->name.')' : '' }}</p></div>
                    <span class="flex items-center gap-1.5 shrink-0">@if($pay->effective_from->isFuture())<span class="badge badge-amber">To come</span>@endif<x-record-actions kind="staff-pay" :record="$pay" :edit="false" /></span>
                </div>
            @empty<p class="text-sm text-gray-600 py-1">Not changed since the employee was added.</p>@endforelse
        </div>
    </x-section>
    <x-section icon="ph-house-line" title="Benefits that are taxed" subtitle="A house, a car or a cheap loan">
        <x-slot:actions><button type="button" class="kade-btn kade-btn-primary kade-btn-sm" onclick="openModal('newBenefit')"><i class="ph ph-plus"></i> Add</button></x-slot:actions>
        <div class="divide-y divide-gray-100">
            @forelse($employee->benefits as $benefit)
                <div class="flex items-center justify-between gap-3 py-3 text-sm"><div class="min-w-0"><p class="font-medium">{{ $benefit->label() }}</p><p class="text-gray-600">From {{ $benefit->first_month }}{{ $benefit->last_month ? ' to '.$benefit->last_month : '' }}</p></div><span class="flex items-center gap-1.5 shrink-0"><x-record-actions kind="staff-benefit" :record="$benefit" /></span></div>
            @empty<p class="text-sm text-gray-600 py-1">None.</p>@endforelse
        </div>
    </x-section>
</div>
