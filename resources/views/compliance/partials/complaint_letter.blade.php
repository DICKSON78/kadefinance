@php
    $t = fn (string $swahili, string $english): string => $sw ? $swahili : $english; $date = fn ($day): string => $day?->format($sw ? 'd/m/Y' : 'd M Y') ?? '';
    $isLender = ! $institution->isInsurer();
@endphp
<x-pdf.page :title="$t('Majibu ya lalamiko', 'Answer to a complaint')" :number="$complaint->number" :institution="$institution" :lang="$sw ? 'sw' : 'en'" :meta="[$t('Lilipokelewa', 'Received') => $date($complaint->received_at), $t('Limejibiwa', 'Answered') => $date($complaint->resolved_at)]">
<div class="lb">{{ $t('Kwa', 'To') }}</div><div class="big">{{ $complaint->complainant_name }}</div>{{ $complaint->contact ?: $complaint->client?->phone }}
<h3>{{ $t('Ulichotueleza', 'What you told us') }}</h3><p class="txt">{!! nl2br(e($complaint->description)) !!}</p>
<h3>{{ $t('Tulichobaini na kuamua', 'What we found and decided') }}</h3><p class="txt">{!! nl2br(e($complaint->response)) !!}</p>
@if($complaint->given_back)<p class="note"><b>{{ $t('Kiasi unachorudishiwa', 'Amount given back to you') }}: TZS {{ number_format($complaint->given_back, 2) }}</b></p>@endif
<h3>{{ $t('Kama hukuridhika', 'If you are not satisfied') }}</h3>
@if($isLender)<p class="txt">{{ $t('Una haki ya kupeleka lalamiko hili Benki Kuu ya Tanzania, kitengo cha kuwalinda watumiaji wa huduma za fedha, bila malipo. Tumia app ya SEMA NA BOT, barua pepe complaints@bot.go.tz, au tovuti www.bot.go.tz. Taja namba ', 'You may take this complaint to the Financial Consumer Protection Unit of the Bank of Tanzania, free of charge. Use the SEMA NA BOT app, the email complaints@bot.go.tz, or www.bot.go.tz. Give the number ') }}<b>{{ $complaint->number }}</b>{{ $t(' na uonyeshe barua hii.', ' and show this letter.') }}</p>
@else<p class="txt">{{ $t('Una haki ya kupeleka lalamiko hili kwa Mamlaka ya Usimamizi wa Bima Tanzania (TIRA) au kwa Msuluhishi wa Migogoro ya Bima (Tanzania Insurance Ombudsman). Taja namba ', 'You may take this complaint to the Tanzania Insurance Regulatory Authority (TIRA) or to the Tanzania Insurance Ombudsman. Give the number ') }}<b>{{ $complaint->number }}</b>.</p>@endif
<x-pdf.signs :people="[[$complaint->resolver?->name ?? $institution->name, $t('Kwa niaba ya ', 'For ').$institution->name, true]]" :stamp="\App\Services\Stamp::onPaper($institution)" />
</x-pdf.page>
