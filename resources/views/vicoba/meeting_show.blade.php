@extends('layouts.app')

@section('title', $meeting->meeting_no.' - '.$group->name)

@section('content')
@php $people = $attendance->keys()->merge($items->keys())->unique()->map(fn ($id) => $attendance->get($id)?->member ?? $items->get($id)->member)->sortBy('name')->values(); $colors = ['Present' => 'green', 'Late' => 'amber', 'Absent' => 'red', 'Excused' => 'gray']; @endphp
<x-page-head :title="'Meeting of '.$meeting->meeting_date->format('d F Y')" :subtitle="$group->name.', '.$meeting->meeting_no.', cycle '.$meeting->cycle_number" :backUrl="route('vicoba.meetings', ['group' => $group->id])">
    <x-slot:actions><a href="{{ route('vicoba.meetings.paper', $meeting) }}" data-look="pdf" data-look-url="{{ route('vicoba.meetings.paper', $meeting) }}" data-look-name="Minutes {{ $meeting->meeting_no }}" class="kade-btn kade-btn-outline"><i class="ph ph-file-pdf"></i> Minutes to sign</a>
        @if($isLast && $group->cycle_status === 'Active' && auth()->user()->can('vicoba.decide'))<button type="button" class="kade-btn kade-btn-outline no-print" onclick="openModal('reverse')"><i class="ph ph-arrow-counter-clockwise"></i> Take back</button>@endif</x-slot:actions>
</x-page-head>
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-arrow-down" label="Came in" :value="number_format($meeting->cash_in)" hint2="From members" />
    <x-stat-card icon="ph-hand-coins" label="Lent out" :value="number_format($meeting->cash_out)" hint2="To members at this meeting" />
    <x-stat-card icon="ph-vault" label="Should be in the box" :value="$meeting->cash_expected === null ? '—' : number_format($meeting->cash_expected)" hint2="Worked out from the records" />
    <x-stat-card icon="ph-hand-palm" label="Counted" :value="$meeting->cash_counted === null ? 'Not counted' : number_format($meeting->cash_counted)" :hint2="$meeting->cash_difference ? ($meeting->cash_difference > 0 ? 'Over by ' : 'Short by ').number_format(abs($meeting->cash_difference)) : ($meeting->cash_counted === null ? 'Nobody wrote the count' : 'It matches')" />
</div>

<section class="card mb-4"><div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table kade-table-dense">
    <thead><tr><th>Member</th><th>Attendance</th><th class="text-right">Shares</th><th class="text-right">Social fund</th><th class="text-right">Fine paid</th><th class="text-right">Loan repaid</th><th class="text-right">New loan</th></tr></thead>
    <tbody>
        @forelse($people as $member)
            @php $item = $items->get($member->id); $status = $attendance->get($member->id)?->status; @endphp
            <tr><td><x-person :of="$member" :href="route('vicoba.passbook', $member->id)" /></td><td>@if($status)<span class="badge badge-{{ $colors[$status] }}">{{ $status }}</span>@endif</td>
                <td class="text-right tabular-nums">{{ $item?->shares ? $item->shares.' ('.number_format($item->share_amount).')' : '' }}</td>
                @foreach(['social_fund', 'fine', 'loan_repayment', 'loan_disbursed'] as $key)<td class="text-right tabular-nums">{{ $item && $item->$key > 0 ? number_format($item->$key) : '' }}</td>@endforeach</tr>
        @empty<tr><td colspan="7" class="text-center py-8 text-gray-500">Nothing was written for this meeting.</td></tr>@endforelse
    </tbody>
    <tfoot><tr class="font-semibold"><td colspan="2">Total</td>@foreach(['shares_collected', 'social_fund_collected', 'fines_collected', 'loan_repayments_collected', 'loans_disbursed'] as $key)<td class="text-right tabular-nums">{{ number_format($meeting->$key) }}</td>@endforeach</tr></tfoot>
</table></div></section>
@if($fines->isNotEmpty())<section class="card p-5 mb-4"><h2 class="font-semibold mb-2">Fines given</h2><ul class="text-sm space-y-1">@foreach($fines as $fine)<li>{{ $fine->member->name }}: {{ $fine->reason }}, TZS {{ number_format($fine->amount) }}{{ $fine->status === 'Paid' ? ', paid' : '' }}</li>@endforeach</ul></section>@endif

<section class="card p-5"><h2 class="font-semibold mb-3">Minutes</h2>
    <form method="POST" action="{{ route('vicoba.meetings.minutes', $meeting) }}" class="space-y-4 no-print">@csrf @method('PUT')
        @php $locked = $meeting->status !== 'Open' && ! auth()->user()->can('vicoba.decide'); @endphp
        @if($meeting->status !== 'Open')<p class="text-sm text-gray-600">{{ $locked ? 'This meeting is closed, so its count and minutes stay as they are.' : 'This meeting is closed. A change is kept in the audit trail with what it was before.' }}</p>@endif
        <fieldset @disabled($locked) class="space-y-4">
        <div class="grid sm:grid-cols-2 gap-4"><x-field label="Place" name="place"><x-form.input name="place" :value="old('place', $meeting->place)" maxlength="255" /></x-field><x-field label="Cash counted in the box (TZS)" name="cash_counted" :error="$errors->first('cash_counted')"><x-form.input type="number" min="0" name="cash_counted" :value="old('cash_counted', $meeting->cash_counted)" /></x-field></div>
        <x-field label="Agenda" name="agenda"><x-form.textarea name="agenda" rows="3" maxlength="2000">{{ old('agenda', $meeting->agenda) }}</x-form.textarea></x-field>
        <x-field label="What was said and decided" name="minutes"><x-form.textarea name="minutes" rows="8" maxlength="20000">{{ old('minutes', $meeting->minutes) }}</x-form.textarea></x-field>
        <div class="flex justify-end">@unless($locked)<button type="submit" class="kade-btn kade-btn-primary">Save minutes</button>@endunless</div>
        </fieldset>
    </form>
    <div class="hidden print:block text-sm space-y-3">@if($meeting->place)<p>Place: {{ $meeting->place }}</p>@endif @if($meeting->agenda)<p><b>Agenda</b><br>{!! nl2br(e($meeting->agenda)) !!}</p>@endif<p>{!! nl2br(e($meeting->minutes ?: $meeting->notes ?: '')) !!}</p><p class="pt-12">Chairperson: ______________________ &nbsp;&nbsp; Secretary: ______________________</p></div>
</section>

@if($isLast && $group->cycle_status === 'Active' && auth()->user()->can('vicoba.decide'))
<x-modal id="reverse" icon="ph-arrow-counter-clockwise" title="Take this meeting back" subtitle="Shares, loans, fines and funds go back to what they were before it"><form method="POST" action="{{ route('vicoba.meeting.reverse', $meeting) }}" class="space-y-4">@csrf
    <x-field label="Reason" name="reversal_reason" required :error="$errors->first('reversal_reason')"><x-form.input name="reversal_reason" required minlength="5" placeholder="e.g. Amounts typed for the wrong member" /></x-field>
    @include('vicoba._foot', ['id' => 'reverse', 'label' => 'Take it back'])</form></x-modal>
@endif
@endsection
