<?php

/*
 * What a paper begins with. kind: document or request; lang: en or sw; needs: what has to be attached before it is sent.
 * {name}, {title}, {department}, {to}, {head}, {institution}, {date} are filled in when it is made.
 */
$line = '…………………………';
$memo = fn (string $head, array $rows, string $body): string => '<p class="w-title">'.$head.'</p><table class="w-plain" style="width:100%"><tbody>'.implode('', array_map(fn (string $name, string $value): string => '<tr><td style="width:22%"><b>'.$name.'</b></td><td>'.$value.'</td></tr>', array_keys($rows), $rows)).'</tbody></table><hr>'.$body;
$letter = fn (string $to, string $subject, string $body, string $close): string => '<p style="text-align:right">{date}</p><p>'.$to.'</p><p><b>'.$subject.'</b></p>'.$body.'<p>'.$close.'</p>';
$table = fn (array $heads, int $rows = 3): string => '<table style="width:100%"><tbody><tr>'.implode('', array_map(fn (string $head): string => '<th>'.$head.'</th>', $heads)).'</tr>'.str_repeat('<tr>'.str_repeat('<td><br></td>', count($heads)).'</tr>', $rows).'</tbody></table>';

return [
    'blank' => ['kind' => 'document', 'group' => 'Plain', 'name' => 'Empty page', 'title' => 'Untitled document', 'icon' => 'ph-file', 'html' => ''],

    // Requests to a department
    'ask_sw' => ['kind' => 'request', 'lang' => 'sw', 'group' => 'Requests', 'name' => 'Barua ya maombi', 'title' => 'Maombi ya …', 'icon' => 'ph-hand-arrow-up',
        'html' => $letter('{head},<br>Mkuu wa Idara ya {to},<br>{institution}.', 'YAH: MAOMBI YA …', '<p>Tafadhali husika na somo tajwa hapo juu.</p><p>Mimi, {name}, wa Idara ya {department}, naomba …</p><p>Sababu za ombi hili ni:</p><ol><li><br></li><li><br></li></ol><p>Naambatanisha nyaraka zinazohitajika. Nitashukuru kwa ushirikiano wako.</p>', 'Wako katika kazi,')],
    'ask' => ['kind' => 'request', 'lang' => 'en', 'group' => 'Requests', 'name' => 'Letter of request', 'title' => 'Request for …', 'icon' => 'ph-hand-arrow-up',
        'html' => $letter('{head},<br>Head of {to},<br>{institution}.', 'RE: REQUEST FOR …', '<p>I, {name}, of the {department} department, ask for …</p><p>The reasons are:</p><ol><li><br></li><li><br></li></ol><p>The papers you need are attached. Thank you for your help.</p>', 'Yours faithfully,')],
    'equipment' => ['kind' => 'request', 'lang' => 'en', 'group' => 'Requests', 'name' => 'Request for equipment', 'title' => 'Request for equipment', 'icon' => 'ph-desktop', 'needs' => ['Quotation'],
        'html' => $memo('Request for equipment', ['To' => 'Head of {to}', 'From' => '{name}, {department}', 'Date' => '{date}'], '<p>The department needs the following:</p>'.$table(['Item', 'How many', 'Price each (TZS)', 'Total (TZS)']).'<p><b>What it is for</b></p><p><br></p><p><b>Needed by</b></p><p><br></p>')],
    'money_sw' => ['kind' => 'request', 'lang' => 'sw', 'group' => 'Requests', 'name' => 'Maombi ya fedha', 'title' => 'Maombi ya fedha za …', 'icon' => 'ph-money', 'needs' => ['Budget'],
        'html' => $memo('Maombi ya fedha', ['Kwa' => 'Mkuu wa Idara ya {to}', 'Kutoka' => '{name}, Idara ya {department}', 'Tarehe' => '{date}'], '<p>Naomba kiasi cha TZS … kwa ajili ya …</p>'.$table(['Maelezo', 'Idadi', 'Bei (TZS)', 'Jumla (TZS)']).'<p>Marejesho ya matumizi yataletwa ndani ya siku … baada ya kazi.</p>')],
    'staff_card' => ['kind' => 'request', 'lang' => 'en', 'group' => 'Requests', 'name' => 'Staff identity card', 'title' => 'Request for a staff identity card', 'icon' => 'ph-identification-badge', 'needs' => ['Passport photo', 'ID card, front'],
        'html' => $memo('Request for a staff identity card', ['To' => 'Head of {to}', 'From' => '{name}, {department}', 'Date' => '{date}'], '<p>Please make a staff identity card with these details:</p><table style="width:100%"><tbody><tr><th style="width:35%">Full name</th><td>{name}</td></tr><tr><th>Job title</th><td>{title}</td></tr><tr><th>Department</th><td>{department}</td></tr><tr><th>Reason</th><td>New employee / lost / out of date</td></tr></tbody></table><p>A passport photo and a copy of the identity card are attached.</p>')],
    'travel' => ['kind' => 'request', 'lang' => 'en', 'group' => 'Requests', 'name' => 'Travel on duty', 'title' => 'Request to travel on duty', 'icon' => 'ph-airplane-takeoff',
        'html' => $memo('Request to travel on duty', ['To' => 'Head of {to}', 'From' => '{name}, {department}', 'Date' => '{date}'], '<table style="width:100%"><tbody><tr><th style="width:35%">Where to</th><td><br></td></tr><tr><th>From day to day</th><td><br></td></tr><tr><th>What for</th><td><br></td></tr><tr><th>Transport</th><td><br></td></tr></tbody></table><p><b>Cost</b></p>'.$table(['What', 'Days', 'A day (TZS)', 'Total (TZS)']))],
    'transfer_sw' => ['kind' => 'request', 'lang' => 'sw', 'group' => 'Requests', 'name' => 'Maombi ya uhamisho', 'title' => 'Maombi ya uhamisho wa kituo cha kazi', 'icon' => 'ph-arrows-left-right', 'needs' => ['Supporting letter'],
        'html' => $letter('{head},<br>Mkuu wa Idara ya {to},<br>{institution}.', 'YAH: MAOMBI YA UHAMISHO WA KITUO CHA KAZI', '<p>Tafadhali husika na somo tajwa hapo juu.</p><p>Mimi, {name}, ni mfanyakazi wa Idara ya {department}. Naomba kuhamishwa kutoka … kwenda … kuanzia tarehe …</p><p>Sababu ya ombi hili ni …</p><p>Natanguliza shukrani.</p>', 'Wako mtiifu,')],

    // Letters and papers of the office
    'letter' => ['kind' => 'document', 'lang' => 'en', 'group' => 'Letters', 'name' => 'Official letter', 'title' => 'Letter to …', 'icon' => 'ph-envelope-simple',
        'html' => $letter('The Manager,<br>…,<br>P.O. Box …,<br>….', 'RE: …', '<p>Dear Sir or Madam,</p><p>We refer to …</p><p><br></p>', 'Yours faithfully,')],
    'letter_sw' => ['kind' => 'document', 'lang' => 'sw', 'group' => 'Letters', 'name' => 'Barua rasmi', 'title' => 'Barua kwa …', 'icon' => 'ph-envelope-simple',
        'html' => $letter('Meneja,<br>…,<br>S.L.P. …,<br>….', 'YAH: …', '<p>Ndugu,</p><p>Tafadhali rejea …</p><p><br></p>', 'Wako katika ujenzi wa Taifa,')],
    'memo' => ['kind' => 'document', 'lang' => 'en', 'group' => 'Letters', 'name' => 'Internal memo', 'title' => 'Memo: …', 'icon' => 'ph-note',
        'html' => $memo('Internal memo', ['To' => 'All staff', 'From' => '{name}, {department}', 'Date' => '{date}', 'Subject' => '…'], '<p><br></p>')],
    'memo_sw' => ['kind' => 'document', 'lang' => 'sw', 'group' => 'Letters', 'name' => 'Dokezo la ndani', 'title' => 'Dokezo: …', 'icon' => 'ph-note',
        'html' => $memo('Dokezo la ndani', ['Kwa' => 'Wafanyakazi wote', 'Kutoka' => '{name}, {department}', 'Tarehe' => '{date}', 'Kuhusu' => '…'], '<p><br></p>')],

    // Longer papers
    'minutes_sw' => ['kind' => 'document', 'lang' => 'sw', 'group' => 'Longer papers', 'name' => 'Muhtasari wa kikao', 'title' => 'Muhtasari wa kikao cha …', 'icon' => 'ph-notebook',
        'html' => '<p class="w-title">Muhtasari wa kikao</p><p style="text-align:center">Kilichofanyika tarehe {date}, …</p><h2>1. Waliohudhuria</h2>'.$table(['Jina', 'Cheo', 'Sahihi']).'<h2>2. Kufungua kikao</h2><p><br></p><h2>3. Yatokanayo na kikao kilichopita</h2><p><br></p><h2>4. Ajenda na maazimio</h2>'.$table(['Azimio', 'Mhusika', 'Tarehe ya mwisho']).'<h2>5. Kufunga kikao</h2><p><br></p>'],
    'report' => ['kind' => 'document', 'lang' => 'en', 'group' => 'Longer papers', 'name' => 'Report', 'title' => 'Report on …', 'icon' => 'ph-chart-bar',
        'html' => '<p class="w-title">Report on …</p><p class="w-subtitle">{department}, {date}</p><h1>1. Summary</h1><p><br></p><h1>2. What was done</h1><p><br></p><h1>3. What was found</h1>'.$table(['Finding', 'Effect', 'What to do']).'<h1>4. What we ask for</h1><p><br></p>'],
    'contract' => ['kind' => 'document', 'lang' => 'en', 'group' => 'Longer papers', 'name' => 'Contract of service', 'title' => 'Contract with …', 'icon' => 'ph-handshake',
        'html' => '<p class="w-title">Contract of service</p><p>This contract is made on {date} between <b>{institution}</b> (“the Client”) and <b>…</b> of P.O. Box … (“the Provider”).</p><h2>1. The work</h2><p><br></p><h2>2. Time</h2><p>The contract begins on … and ends on ….</p><h2>3. Price and payment</h2><p>The Client pays TZS … within … days of a proper invoice.</p><h2>4. Ending the contract</h2><p>Either side may end it with … days of written notice.</p><h2>5. Disputes</h2><p>The laws of Tanzania apply. The sides try to agree first.</p><table class="w-plain" style="width:100%"><tbody><tr><td><p>For the Client</p><p>Name: '.$line.'</p><p>Signature: '.$line.'</p></td><td><p>For the Provider</p><p>Name: '.$line.'</p><p>Signature: '.$line.'</p></td></tr></tbody></table>'],
    'policy' => ['kind' => 'document', 'lang' => 'en', 'group' => 'Longer papers', 'name' => 'Policy', 'title' => 'Policy on …', 'icon' => 'ph-book-open-text',
        'html' => '<p class="w-title">Policy on …</p><p class="w-subtitle">In force from {date}</p><h1>1. Why we have it</h1><p><br></p><h1>2. Whom it binds</h1><p><br></p><h1>3. Rules</h1><ol><li><br></li></ol><h1>4. Who sees to it</h1><p><br></p>'],
];
