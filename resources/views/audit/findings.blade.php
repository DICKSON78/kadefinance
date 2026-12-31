@extends('layouts.app')
@section('title', 'Findings - FedhaDesk')
@section('content')
@php use App\Models\AuditFinding; use App\Support\Money; $open = $all->where('status', '!=', 'Closed'); $late = $all->filter->isLate(); $me = auth()->user(); @endphp
<x-page-head title="Findings" subtitle="What the audit found, what management answered, and how it ended"><x-slot:actions><button type="button" data-audit class="kade-btn kade-btn-primary" onclick="openModal('raiseFinding')"><i class="ph ph-plus"></i> Write a finding</button></x-slot:actions></x-page-head>
<x-stat-cards :cards="[
    ['ph-flag', 'Open', number_format($all->where('status', 'Open')->count()), $late->count() ? $late->count().' past the day to answer' : 'None is late'],
    ['ph-chat-text', 'Answered', number_format($all->where('status', 'Answered')->count()), 'Waiting for the auditor to decide'],
    ['ph-check-circle', 'Closed', number_format($all->where('status', 'Closed')->count()), 'Of '.$all->count().' written'],
    ['ph-coins', 'Money in question', Money::short($open->sum('amount')), $open->where('risk', 'High')->count().' of high risk'],
]" />
<div class="flex flex-wrap gap-2 mb-4"><a href="{{ route('audit.findings') }}" class="kade-chip {{ $status ? '' : 'active' }}">All</a>@foreach(array_keys(AuditFinding::STATUSES) as $value)<a href="{{ route('audit.findings', ['status' => $value]) }}" class="kade-chip {{ $status === $value ? 'active' : '' }}">{{ $value }}</a>@endforeach</div>
<section class="card"><x-list-tools :rows="$findings" />
<div class="divide-y divide-[#E8EBF3]">
    @forelse($findings as $finding)
    <article class="px-5 py-5">
        <div class="flex flex-wrap items-start justify-between gap-3"><div class="min-w-0"><h2 class="font-semibold">{{ $finding->title }}</h2><p class="text-sm text-gray-600">{{ $finding->finding_no }}, {{ $finding->creator?->name ?? 'somebody who left' }}, {{ $finding->created_at->format('d M Y') }}@if($finding->amount), TZS {{ number_format($finding->amount) }}@endif</p></div>
            <div class="flex items-center gap-2"><span class="badge badge-{{ AuditFinding::RISKS[$finding->risk] }}">{{ $finding->risk }} risk</span><span class="badge badge-{{ AuditFinding::STATUSES[$finding->status] }}">{{ $finding->status }}</span></div></div>
        <p class="mt-3 whitespace-pre-line break-words max-w-4xl">{{ $finding->detail }}</p>
        @if($finding->advice)<p class="mt-3 max-w-4xl"><strong class="font-medium">To be done:</strong> {{ $finding->advice }}</p>@endif
        @if($finding->answer)<div class="mt-4 rounded-xl bg-[#F4F6FB] p-4 max-w-4xl"><p class="text-sm font-medium">{{ $finding->answerer?->name ?? 'Management' }} answered on {{ $finding->answered_at->format('d M Y') }}</p><p class="mt-1 whitespace-pre-line break-words">{{ $finding->answer }}</p></div>@endif
        @if($finding->closing_note)<div class="mt-3 rounded-xl {{ $finding->status === 'Closed' ? 'bg-[#EDF7F1]' : 'bg-[#FDF3E7]' }} p-4 max-w-4xl"><p class="text-sm font-medium">{{ $finding->status === 'Closed' ? ($finding->closer?->name ?? 'The auditor').' closed it on '.$finding->closed_at->format('d M Y') : 'Sent back for another answer' }}</p><p class="mt-1 break-words">{{ $finding->closing_note }}</p></div>@endif
        <div class="mt-4 flex flex-wrap items-center gap-2">
            @if($finding->status === 'Open')
                @unless($me->isAuditor())<button type="button" data-audit class="kade-btn kade-btn-primary kade-btn-sm" onclick="document.querySelector('#answerFinding form').action = @js(route('audit.findings.answer', $finding)); openModal('answerFinding')"><i class="ph ph-chat-text"></i> Answer</button>@endunless
                @if($finding->answer_by)<span class="text-sm {{ $finding->isLate() ? 'text-red-700 font-medium' : 'text-gray-600' }}">Answer by {{ $finding->answer_by->format('d M Y') }}</span>@endif
            @elseif($finding->status === 'Answered' && $finding->answered_by !== $me->id && ($me->isAuditor() || ! $finding->creator?->isAuditor()))
                <button type="button" data-audit class="kade-btn kade-btn-primary kade-btn-sm" onclick="document.querySelector('#closeFinding form').action = @js(route('audit.findings.close', $finding)); openModal('closeFinding')"><i class="ph ph-check"></i> Close</button>
                <button type="button" data-audit class="kade-btn kade-btn-outline kade-btn-sm" onclick="document.querySelector('#backFinding form').action = @js(route('audit.findings.reopen', $finding)); openModal('backFinding')"><i class="ph ph-arrow-u-up-left"></i> Not enough</button>
            @endif
        </div>
    </article>
    @empty<x-empty icon="ph-flag" title="No findings here" subtitle="Open a check on the audit desk and write down what you see." />@endforelse
</div></section>
@if($findings->hasPages())<div class="mt-4">{{ $findings->links() }}</div>@endif
@include('audit._raise_modal')
@foreach([['answerFinding', 'ph-chat-text', 'Answer the finding', 'What was done, or why it is so', 'answer', 'Save answer', 3000], ['closeFinding', 'ph-check-circle', 'Close the finding', 'Write what you saw that makes the answer enough', 'note', 'Close', 1000], ['backFinding', 'ph-arrow-u-up-left', 'The answer is not enough', 'Write what is still missing', 'note', 'Send back', 1000]] as [$modal, $icon, $title, $subtitle, $field, $label, $most])
<x-modal :id="$modal" :icon="$icon" :title="$title" :subtitle="$subtitle"><form method="POST" action="" class="space-y-4">@csrf<x-form.textarea :name="$field" rows="5" :maxlength="$most" :aria-label="$subtitle" required></x-form.textarea>@include('insurer._buttons', ['modal' => $modal, 'label' => $label])</form></x-modal>
@endforeach
@endsection
