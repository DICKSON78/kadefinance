@php
    $t = fn (string $swahili, string $english): string => $sw ? $swahili : $english; $date = fn ($day): string => $day?->format($sw ? 'd/m/Y' : 'd M Y') ?? '';
    $day = $loan->refused_on ?? $decision?->decided_at ?? $loan->updated_at; $reasons = $sw ? \App\Models\Loan::REFUSALS_SW : \App\Models\Loan::REFUSALS; $known = $loan->refusal_reason !== 'other' ? ($reasons[$loan->refusal_reason] ?? null) : null;
    // What the officer wrote stands after the reason that was picked.
    $more = trim(\Illuminate\Support\Str::after((string) $decision?->note, (string) (\App\Models\Loan::REFUSALS[$loan->refusal_reason] ?? '')), '. ');
@endphp
<x-pdf.page :title="$t('Majibu ya maombi ya mkopo', 'Answer to a loan application')" :number="$loan->loan_no" :institution="$institution" :lang="$sw ? 'sw' : 'en'" :meta="[$t('Maombi', 'Applied') => $date($loan->application_date), $t('Majibu', 'Answered') => $date($day)]">
<div class="lb">{{ $t('Kwa', 'To') }}</div><div class="big">{{ $loan->client?->full_name }}</div>{{ $loan->client?->phone }}
<p class="txt" style="margin:4mm 0">{{ $t('Asante kwa kuomba mkopo wa ', 'Thank you for asking us for a loan of ') }}<b>TZS {{ number_format((float) $loan->applied_amount) }}</b>, {{ $loan->product?->name }}. {{ $t('Tumepitia maombi yako na kwa sasa hatukuweza kuyakubali.', 'We looked at your application and cannot accept it at this time.') }}</p>
<h3>{{ $t('Sababu', 'Why') }}</h3><p class="txt"><b>{{ $known ?? $more ?: $t('Fika ofisini tukueleze', 'Visit us and we will explain') }}</b>@if($known && $more)<br>{{ $more }}@endif</p>
@if($bureau)<p class="txt">{{ $t('Tulizingatia pia taarifa ya ', 'We also looked at the report of ') }}{{ $bureau->bureau }}, {{ $date($bureau->reported_on) }}. {{ $t('Kama kuna kosa ndani yake, omba lirekebishwe huko.', 'If anything in it is wrong, ask them to correct it.') }}</p>@endif
<h3>{{ $t('Unaweza kufanya nini', 'What you can do') }}</h3><p class="txt">{{ $t('Unaweza kuomba tena hali ikibadilika. Kama huridhiki na uamuzi huu, leta lalamiko kwetu. Kama bado huridhiki na majibu yetu, peleka Benki Kuu ya Tanzania bila malipo: app ya SEMA NA BOT, complaints@bot.go.tz au www.bot.go.tz.', 'You may apply again when things change. If you do not agree with this decision, bring us a complaint. If our answer does not satisfy you, take it to the Bank of Tanzania free of charge: the SEMA NA BOT app, complaints@bot.go.tz or www.bot.go.tz.') }}</p>
<x-pdf.signs :people="[[$t('Jina na sahihi', 'Name and signature'), $t('Kwa niaba ya ', 'For ').$institution->name, true]]" :stamp="\App\Services\Stamp::onPaper($institution)" />
</x-pdf.page>
