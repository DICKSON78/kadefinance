<!DOCTYPE html>
<html translate="no" lang="{{ in_array($paper, ['constitution', 'consent'], true) ? 'sw' : 'en' }}">
@php $legal = app(\App\Services\VicobaPapers::class)->legalName($group); $profile = $group->council_profile ?? []; $lines = max($members->count(), 10); @endphp
<head><meta name="color-scheme" content="only light"><meta name="google" content="notranslate"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>{{ $legal }}</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600;700&display=swap" rel="stylesheet"><style>
    body{font-family:Poppins,sans-serif;color:#000;margin:0;background:#eef0f2;line-height:1.55;font-size:13.5px}
    main{background:#fff;max-width:190mm;margin:24px auto;padding:20mm 18mm;box-shadow:0 2px 14px rgba(0,0,0,.12)}
    h1{font-size:20px;text-align:center;text-transform:uppercase;margin:0 0 6px} h2{font-size:16px;margin:22px 0 4px} .sub{text-align:center;margin:0 0 20px}
    table{width:100%;border-collapse:collapse;margin-top:14px} th{background:#ebebeb;font-weight:600;print-color-adjust:exact;-webkit-print-color-adjust:exact}th,td{border:1px solid #000;padding:7px 9px;text-align:left} .n{width:28px}
    .is-framed .print{display:none}.print{position:fixed;top:16px;right:16px;background:#2F5D5B;color:#fff;border:0;border-radius:10px;padding:10px 18px;font:600 14px Poppins,sans-serif;cursor:pointer}
    @media (max-width:700px){main{margin:0;padding:18px}} @media print{body{background:#fff}main{box-shadow:none;margin:0;padding:0;max-width:none}.print{display:none}tr,h2{break-inside:avoid;break-after:auto}h2{break-after:avoid}@page{size:A4;margin:18mm 16mm}}
</style></head>
<body><script>if (window !== window.top) { document.documentElement.classList.add('is-framed'); }</script><button class="print" onclick="window.print()">Print</button><main>
@if($paper === 'constitution')
    <h1>Katiba ya {{ $legal }}</h1><p class="sub">Imeandaliwa kwa mujibu wa Kanuni ya 6(2) ya Kanuni za Huduma Ndogo za Fedha (Vikundi vya Kijamii vya Huduma Ndogo za Fedha) za Mwaka 2019, GN 678</p>
    @foreach($sections as $part)<h2>{{ $loop->iteration }}. {{ $part['title'] }}</h2><div>{!! nl2br(e($part['text'])) !!}</div>@endforeach
    <h2>Sahihi za wanachama</h2><p>Sisi wanachama tumeisoma katiba hii, tumeielewa na tumeikubali leo tarehe ______________________.</p>
    <table><thead><tr><th class="n"></th><th>Jina</th><th>Cheo</th><th>Sahihi</th></tr></thead><tbody>@for($at = 0; $at < $lines; $at++)<tr><td>{{ $at + 1 }}</td><td>{{ $members[$at]->name ?? '' }}</td><td>{{ ['Chairperson' => 'Mwenyekiti', 'Secretary' => 'Katibu', 'Treasurer' => 'Mweka Hazina', 'Money counter' => 'Mhesabu fedha', 'Key holder' => 'Mtunza funguo'][$members[$at]->role ?? ''] ?? (isset($members[$at]) ? 'Mwanachama' : '') }}</td><td></td></tr>@endfor</tbody></table>
@elseif($paper === 'consent')
    <h1>Ridhaa ya kushirikisha taarifa za mikopo</h1><p class="sub">{{ $legal }}<br>Kanuni ya 27(3) ya GN 678 ya mwaka 2019</p>
    <p>Sisi wanachama tuliosaini hapa chini tunakiruhusu kikundi chetu kuomba, kupokea na kutoa taarifa zetu za mikopo kwa wakopeshaji na kwa taasisi za kumbukumbu za mikopo (credit reference bureau). Taarifa hizo ni pamoja na jina, kitambulisho, tarehe ya kuzaliwa, makazi, mikopo tunayodaiwa na jinsi tunavyoirejesha.</p>
    <table><thead><tr><th class="n"></th><th>Jina</th><th>Namba ya kitambulisho</th><th>Sahihi</th><th>Tarehe</th></tr></thead><tbody>@for($at = 0; $at < $lines; $at++)<tr><td>{{ $at + 1 }}</td><td>{{ $members[$at]->name ?? '' }}</td><td>{{ $members[$at]->client->id_number ?? '' }}</td><td></td><td></td></tr>@endfor</tbody></table>
@elseif($paper === 'resolution')
    <p class="sub">Form No. 1<br>(Made under regulation 8(2)(c))</p><h1>Resolution for formation of a community microfinance group</h1>
    <p>We the undersigned in the meeting held on ______________________ at {{ $group->config['meeting_place'] ?: '______________________' }} have agreed and resolved to form a community microfinance group by the name of <b>{{ $legal }}</b>.</p>
    <table><thead><tr><th class="n"></th><th>Name</th><th>Signature</th></tr></thead><tbody>@for($at = 0; $at < $lines; $at++)<tr><td>{{ $at + 1 }}</td><td>{{ $members[$at]->name ?? '' }}</td><td></td></tr>@endfor</tbody></table>
@else
    <p class="sub">Form No. 2<br>(Made under regulation 8(1))</p><h1>Application for registration of a community microfinance group</h1>
    <p>TO: THE GOVERNOR, BANK OF TANZANIA<br>P. O. Box ______________________</p><p>OR</p><p>TO: DELEGATED AUTHORITY{{ filled($profile['council'] ?? null) ? ', '.$profile['council'] : '' }}<br>P. O. Box ______________________</p>
    <p><b>RE: APPLICATION FOR REGISTRATION OF {{ mb_strtoupper($legal) }}</b></p>
    <ol><li>We the undersigned, on behalf of the members of the proposed community microfinance group, do hereby apply for the registration of the above named community microfinance group under the Microfinance Act, 2018.</li>
    <li>Pursuant to regulation 8(2), we hereby enclose our application together with the following:<br>(a) two copies of the constitution duly signed by all members;<br>(b) two copies of the minutes of initial and formation meetings duly signed by all members;<br>(c) members’ resolutions to form and register a community microfinance group;<br>(d) proposed organizational structure and names of proposed leaders;<br>(e) list of initial members and evidence of payment of membership subscription; and<br>(f) a letter of reference from the ward or village authority.</li>
    <li>The group’s physical address or place for carrying out its microfinance business: {{ implode(', ', array_filter([$group->config['meeting_place'], filled($profile['ward'] ?? null) ? 'Ward: '.$profile['ward'] : null, $profile['council'] ?? null])) ?: '____________________________________________' }}.</li>
    <li>We also declare that the information given above including the enclosures, is correct to the best of our knowledge and belief.</li></ol>
    @php $leaders = $members->whereIn('role', \App\Services\GroupReadiness::LEADERS)->sortBy(fn ($member) => array_search($member->role, \App\Services\GroupReadiness::LEADERS))->values(); @endphp
    <table><thead><tr><th class="n"></th><th>Name</th><th>Post</th><th>Signature</th></tr></thead><tbody>@for($at = 0; $at < max(4, $leaders->count()); $at++)<tr><td>{{ $at + 1 }}</td><td>{{ $leaders[$at]->name ?? '' }}</td><td>{{ $leaders[$at]->role ?? '' }}</td><td></td></tr>@endfor</tbody></table>
    <h2>List of members ({{ $members->count() }})</h2><table><thead><tr><th class="n"></th><th>Name</th><th>Phone</th><th>ID number</th></tr></thead><tbody>@foreach($members as $member)<tr><td>{{ $loop->iteration }}</td><td>{{ $member->name }}</td><td>{{ $member->client?->phone }}</td><td>{{ $member->client?->id_number }}</td></tr>@endforeach</tbody></table>
@endif
</main></body></html>
