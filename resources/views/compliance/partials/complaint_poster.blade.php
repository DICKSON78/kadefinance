@php
    use App\Models\Complaint;
    $t = fn (string $swahili, string $english): string => $sw ? $swahili : $english;
    $names = ['Loan' => 'Mkopo', 'Savings' => 'Akiba', 'Mobile money' => 'Malipo ya simu', 'Bank transfer' => 'Uhamisho wa benki', 'Charges' => 'Ada na makato', 'Staff' => 'Mfanyakazi', 'Other' => 'Mengineyo', 'Claim' => 'Madai', 'Premium' => 'Malipo ya bima', 'Policy' => 'Mkataba wa bima', 'Agent or broker' => 'Wakala au dalali'];
    $time = fn (int $hours): string => $hours > 24 ? $t('Siku ', '').intdiv($hours, 24).$t('', ' days') : $t('Saa ', '').$hours.$t('', ' hours');
@endphp
<x-pdf.page :title="$t('Una lalamiko?', 'Any complaint?')" :institution="$institution" :lang="$sw ? 'sw' : 'en'" foot=" ">
<x-slot:style>body{font-size:11pt}.itm td{font-size:11pt;padding:2.4mm 3mm}.itm th{font-size:9pt}h3{font-size:11.5pt;margin:7mm 0 2.5mm}.txt{font-size:11pt}.txt li{margin-bottom:1.6mm}</x-slot:style>
<p class="big" style="font-size:14pt">{{ $t('Tuambie. Ni bure, na utajibiwa kwa maandishi.', 'Tell us. It is free, and you get a written answer.') }}</p>
<h3>1. {{ $t('Lete lalamiko lako', 'Bring your complaint') }}</h3><ul class="txt"><li>{{ $t('Fika ofisini', 'Come to the office') }}{{ $institution->address ? ': '.$institution->address : '' }}</li>@if($institution->phone)<li>{{ $t('Piga simu', 'Call') }}: <b>{{ $institution->phone }}</b></li>@endif @if($institution->email)<li>{{ $t('Andika barua pepe', 'Write an email') }}: <b>{{ $institution->email }}</b></li>@endif<li>{{ $t('Andika barua', 'Write a letter') }}</li></ul>
<h3>2. {{ $t('Pokea namba ya lalamiko', 'Get the number of your complaint') }}</h3><p class="txt">{{ $t('Utapewa namba hapo hapo. Itunze, ndiyo ya kufuatilia.', 'You get it at once. Keep it, and follow up with it.') }}</p>
<h3>3. {{ $t('Subiri majibu kwa muda huu', 'The answer comes within') }}</h3>
<table class="itm"><thead><tr><th>{{ $t('Lalamiko kuhusu', 'Complaint about') }}</th><th>{{ $t('Muda', 'Time') }}</th></tr></thead><tbody>@foreach($times as $about => $hours)<tr><td>{{ $sw ? $names[$about] : $about }}</td><td><b>{{ $time($hours) }}</b></td></tr>@endforeach</tbody></table>
<p class="quiet" style="font-size:9pt">{{ $t('Muda ukihitajika zaidi utaambiwa mapema, na sababu yake.', 'If more time is needed, you are told before, with the reason.') }}</p>
<h3>4. {{ $t('Hukuridhika? Nenda mbele', 'Not satisfied? Go further') }}</h3>
@if($insurer)<p class="txt">{{ $t('Mamlaka ya Usimamizi wa Bima Tanzania (TIRA), au Msuluhishi wa Migogoro ya Bima.', 'The Tanzania Insurance Regulatory Authority (TIRA), or the Tanzania Insurance Ombudsman.') }}</p>
@else<p class="txt">{{ $t('Benki Kuu ya Tanzania, bila malipo: app ya', 'Bank of Tanzania, free of charge: the') }} <b>SEMA NA BOT</b>{{ $t(', barua pepe', ' app, email') }} <b>complaints@bot.go.tz</b>, <b>www.bot.go.tz</b></p>@endif
</x-pdf.page>
