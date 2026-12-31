{{-- Which papers are asked for, and when. $chosen paper => time. --}}
<div class="grid md:grid-cols-2 gap-x-8">
    @foreach(\App\Services\LoanPapers::PAPERS as $key => [$label])
        <div class="flex items-center justify-between gap-3 py-2 border-b border-[#EDF0F9]"><label class="text-sm" for="paper_{{ $key }}">{{ $label }}</label>
            <div class="w-44 shrink-0"><x-form.select id="paper_{{ $key }}" name="papers[{{ $key }}]"><option value="">Not needed</option>@foreach(\App\Services\LoanPapers::TIMES as $time => $said)<option value="{{ $time }}" @selected(($chosen[$key] ?? '') === $time)>{{ $said }}</option>@endforeach</x-form.select></div></div>
    @endforeach
</div>
