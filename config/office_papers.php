<?php

/*
 * What a paper begins with. kind: document or request; lang: the language its spelling is checked in; about: a few words on what it is for; needs: what has to be attached before it is sent.
 * {name}, {title}, {department}, {to}, {head}, {institution}, {date} are filled in when it is made.
 */
$line = '…………………………';
$memo = fn (string $head, array $rows, string $body): string => '<p class="w-title">'.$head.'</p><table class="w-plain" style="width:100%"><tbody>'.implode('', array_map(fn (string $name, string $value): string => '<tr><td style="width:22%"><b>'.$name.'</b></td><td>'.$value.'</td></tr>', array_keys($rows), $rows)).'</tbody></table><hr>'.$body;
$letter = fn (string $to, string $subject, string $body, string $close): string => '<p style="text-align:right">{date}</p><p>'.$to.'</p><p><b>'.$subject.'</b></p>'.$body.'<p>'.$close.'</p>';
$table = fn (array $heads, int $rows = 3): string => '<table style="width:100%"><tbody><tr>'.implode('', array_map(fn (string $head): string => '<th>'.$head.'</th>', $heads)).'</tr>'.str_repeat('<tr>'.str_repeat('<td><br></td>', count($heads)).'</tr>', $rows).'</tbody></table>';

// Papers that bind: who the sides are, numbered clauses that stand in a table without lines, and places to sign.
$mid = fn (string $word): string => '<p style="text-align:center;margin-top:8pt;letter-spacing:1.4pt"><b>'.$word.'</b></p>';
$rows = fn (array $of): string => '<table class="w-plain" style="width:100%"><tbody>'.implode('', array_map(fn (array $row): string => '<tr><td style="width:8%">'.$row[0].'</td><td style="text-align:justify">'.$row[1].'</td></tr>', $of)).'</tbody></table>';
$clauses = function (array $of) use ($rows): string {
    $all = [];
    $number = 0;
    foreach ($of as $title => $points) {
        $number++;
        foreach ($points as $at => $point) {
            $own = $number.'.'.($at + 1);
            // The heading stands in the row of its first point, so that it is never left alone at the foot of a page.
            $all[] = $at === 0 ? ['<p style="margin-top:7pt"><b>'.$number.'.</b></p><p>'.$own.'</p>', '<p style="margin-top:7pt;text-align:left"><b>'.mb_strtoupper($title).'</b></p><p>'.$point.'</p>'] : ['<p>'.$own.'</p>', '<p>'.$point.'</p>'];
        }
    }

    return $rows($all);
};
// Their heading stands in the first row too, so that it is never left alone.
$signs = function (array $sides, array $asks, ?string $head = null) use ($line): string {
    $cell = fn (string $side, string $above): string => '<td style="width:50%;padding-top:10pt">'.$above.'<p>'.$side.'</p>'.implode('', array_map(fn (string $ask): string => '<p style="margin-top:9pt">'.$ask.': '.$line.'</p>', $asks)).'</td>';
    $above = $head ? ['<p><b>'.$head.'</b></p>', '<p><br></p>'] : ['', ''];

    return '<table class="w-plain" style="width:100%"><tbody>'.implode('', array_map(fn (array $pair, int $at): string => '<tr>'.implode('', array_map(fn (string $side, int $of): string => $cell($side, $at === 0 ? $above[$of] : ''), $pair, array_keys($pair))).'</tr>', array_chunk($sides, 2), array_keys(array_chunk($sides, 2)))).'</tbody></table>';
};
$contract = fn (string $title, string $made, array $words, array $sides, array $why, array $of, string $signs): string => '<p class="w-title" style="letter-spacing:1pt">'.mb_strtoupper($title).'</p><p style="margin-top:12pt">'.$made.'</p>'
    .$mid($words[0]).$rows([['(1)', $sides[0]]]).$mid($words[1]).$rows([['(2)', $sides[1]]])
    .$mid($words[2]).$rows(array_map(fn (string $one, int $at): array => ['('.chr(65 + $at).')', $one], $why, array_keys($why))).$mid($words[3]).$clauses($of)
    .$signs;
$binds = ['points' => 10, 'spacing' => 1.45, 'right' => 22, 'bottom' => 22];
$english = ['BETWEEN', 'AND', 'WHEREAS', 'NOW THE PARTIES AGREE AS FOLLOWS'];
$quotation = function (array $w) use ($rows): string {
    $right = 'text-align:right';
    $cells = fn (array $of, string $tag): string => '<tr>'.implode('', array_map(fn (string $one, int $at): string => '<'.$tag.' style="width:'.[7, 43, 10, 19, 21][$at].'%'.($at > 1 ? ';text-align:right' : '').'">'.$one.'</'.$tag.'>', $of, array_keys($of))).'</tr>';
    $sum = fn (string $name, string $value): string => '<tr><td colspan="4" style="'.$right.'">'.$name.'</td><td style="'.$right.'">'.$value.'</td></tr>';

    return '<table class="w-plain" style="width:100%"><tbody><tr><td style="width:55%"><p><b>'.$w['for'].'</b></p><p>…<br>'.$w['box'].'<br>'.$w['phone'].'</p></td><td style="'.$right.'"><p style="font-size:20pt;letter-spacing:1pt"><b>'.$w['title'].'</b></p><p>'.$w['no'].': <b>…</b><br>'.$w['date'].': <b>{date}</b><br>'.$w['until'].': <b>…</b></p></td></tr></tbody></table>'
        .'<p style="margin-top:10pt">'.$w['words'].'</p><table style="width:100%"><tbody>'.$cells($w['heads'], 'th').implode('', array_map(fn (int $at): string => $cells([(string) $at, '<br>', '<br>', '<br>', '<br>'], 'td'), [1, 2, 3, 4])).$sum($w['sub'], '<br>').$sum($w['vat'], '<br>').$sum('<b>'.$w['total'].'</b>', '<b>…</b>').'</tbody></table>'
        .'<p><b>'.$w['in_words'].':</b> …</p><p style="margin-top:10pt"><b>'.$w['terms'].'</b></p>'.$rows(array_map(fn (string $one, int $at): array => [($at + 1).'.', $one], $w['points'], array_keys($w['points'])));
};

return [
    'blank' => ['kind' => 'document', 'group' => 'Plain', 'name' => 'Empty page', 'about' => 'A4, nothing on it', 'title' => 'Untitled document', 'icon' => 'ph-file', 'html' => ''],

    // Requests to a department
    'ask' => ['kind' => 'request', 'lang' => 'en', 'group' => 'Requests', 'name' => 'Letter of request', 'about' => 'Ask another department for something', 'title' => 'Request for …', 'icon' => 'ph-hand-arrow-up',
        'html' => $letter('{head},<br>Head of {to},<br>{institution}.', 'RE: REQUEST FOR …', '<p>I, {name}, of the {department} department, ask for …</p><p>The reasons are:</p><ol><li><br></li><li><br></li></ol><p>The papers you need are attached. Thank you for your help.</p>', 'Yours faithfully,')],
    'equipment' => ['kind' => 'request', 'lang' => 'en', 'group' => 'Requests', 'name' => 'Request for equipment', 'about' => 'With a quotation attached', 'title' => 'Request for equipment', 'icon' => 'ph-desktop', 'needs' => ['Quotation'],
        'html' => $memo('Request for equipment', ['To' => 'Head of {to}', 'From' => '{name}, {department}', 'Date' => '{date}'], '<p>The department needs the following:</p>'.$table(['Item', 'How many', 'Price each (TZS)', 'Total (TZS)']).'<p><b>What it is for</b></p><p><br></p><p><b>Needed by</b></p><p><br></p>')],
    'money' => ['kind' => 'request', 'lang' => 'en', 'group' => 'Requests', 'name' => 'Request for money', 'about' => 'With a budget attached', 'title' => 'Request for money for …', 'icon' => 'ph-money', 'needs' => ['Budget'],
        'html' => $memo('Request for money', ['To' => 'Head of {to}', 'From' => '{name}, {department}', 'Date' => '{date}'], '<p>I ask for TZS … for …</p>'.$table(['Description', 'Quantity', 'Price each (TZS)', 'Total (TZS)']).'<p>An account of how the money was used is given within … days after the work.</p>')],
    'staff_card' => ['kind' => 'request', 'lang' => 'en', 'group' => 'Requests', 'name' => 'Staff identity card', 'about' => 'With a passport photo', 'title' => 'Request for a staff identity card', 'icon' => 'ph-identification-badge', 'needs' => ['Passport photo', 'ID card, front'],
        'html' => $memo('Request for a staff identity card', ['To' => 'Head of {to}', 'From' => '{name}, {department}', 'Date' => '{date}'], '<p>Please make a staff identity card with these details:</p><table style="width:100%"><tbody><tr><th style="width:35%">Full name</th><td>{name}</td></tr><tr><th>Job title</th><td>{title}</td></tr><tr><th>Department</th><td>{department}</td></tr><tr><th>Reason</th><td>New employee / lost / out of date</td></tr></tbody></table><p>A passport photo and a copy of the identity card are attached.</p>')],
    'travel' => ['kind' => 'request', 'lang' => 'en', 'group' => 'Requests', 'name' => 'Travel on duty', 'about' => 'Where, when and the cost', 'title' => 'Request to travel on duty', 'icon' => 'ph-airplane-takeoff',
        'html' => $memo('Request to travel on duty', ['To' => 'Head of {to}', 'From' => '{name}, {department}', 'Date' => '{date}'], '<table style="width:100%"><tbody><tr><th style="width:35%">Where to</th><td><br></td></tr><tr><th>From day to day</th><td><br></td></tr><tr><th>What for</th><td><br></td></tr><tr><th>Transport</th><td><br></td></tr></tbody></table><p><b>Cost</b></p>'.$table(['What', 'Days', 'A day (TZS)', 'Total (TZS)']))],
    'transfer' => ['kind' => 'request', 'lang' => 'en', 'group' => 'Requests', 'name' => 'Request for a transfer', 'about' => 'To another branch or office', 'title' => 'Request to move to another place of work', 'icon' => 'ph-arrows-left-right', 'needs' => ['Supporting letter'],
        'html' => $letter('{head},<br>Head of {to},<br>{institution}.', 'RE: REQUEST TO MOVE TO ANOTHER PLACE OF WORK', '<p>I, {name}, work in the {department} department. I ask to be moved from … to … beginning on …</p><p>The reason is …</p><p>Thank you for considering this request.</p>', 'Yours faithfully,')],

    // Letters and papers of the office
    'letter' => ['kind' => 'document', 'lang' => 'en', 'group' => 'Letters', 'name' => 'Official letter', 'about' => 'To somebody outside the office', 'title' => 'Letter to …', 'icon' => 'ph-envelope-simple',
        'html' => $letter('The Manager,<br>…,<br>P.O. Box …,<br>….', 'RE: …', '<p>Dear Sir or Madam,</p><p>We refer to …</p><p><br></p>', 'Yours faithfully,')],
    'memo' => ['kind' => 'document', 'lang' => 'en', 'group' => 'Letters', 'name' => 'Internal memo', 'about' => 'To the people of the office', 'title' => 'Memo: …', 'icon' => 'ph-note',
        'html' => $memo('Internal memo', ['To' => 'All staff', 'From' => '{name}, {department}', 'Date' => '{date}', 'Subject' => '…'], '<p><br></p>')],

    // Longer papers
    'minutes' => ['kind' => 'document', 'lang' => 'en', 'group' => 'Longer papers', 'name' => 'Minutes of a meeting', 'about' => 'Who came and what was decided', 'title' => 'Minutes of the meeting of …', 'icon' => 'ph-notebook',
        'html' => '<p class="w-title">Minutes of the meeting</p><p style="text-align:center">Held on {date}, at …</p><h2>1. Who was there</h2>'.$table(['Name', 'Position', 'Signature']).'<h2>2. Opening</h2><p><br></p><h2>3. Matters from the last meeting</h2><p><br></p><h2>4. Agenda and decisions</h2>'.$table(['Decision', 'Who does it', 'By when']).'<h2>5. Closing</h2><p><br></p>'],
    'report' => ['kind' => 'document', 'lang' => 'en', 'group' => 'Longer papers', 'name' => 'Report', 'about' => 'Findings and what to do', 'title' => 'Report on …', 'icon' => 'ph-chart-bar',
        'html' => '<p class="w-title">Report on …</p><p class="w-subtitle">{department}, {date}</p><h1>1. Summary</h1><p><br></p><h1>2. What was done</h1><p><br></p><h1>3. What was found</h1>'.$table(['Finding', 'Effect', 'What to do']).'<h1>4. What we ask for</h1><p><br></p>'],
    'policy' => ['kind' => 'document', 'lang' => 'en', 'group' => 'Longer papers', 'name' => 'Policy', 'about' => 'Rules everybody follows', 'title' => 'Policy on …', 'icon' => 'ph-book-open-text',
        'html' => '<p class="w-title">Policy on …</p><p class="w-subtitle">In force from {date}</p><h1>1. Why we have it</h1><p><br></p><h1>2. Whom it binds</h1><p><br></p><h1>3. Rules</h1><ol><li><br></li></ol><h1>4. Who sees to it</h1><p><br></p>'],

    // Contracts and quotations
    'contract' => ['kind' => 'document', 'lang' => 'en', 'group' => 'Contracts and quotations', 'name' => 'Contract of service', 'about' => 'With a supplier or a provider', 'title' => 'Contract with …', 'icon' => 'ph-handshake', 'settings' => $binds,
        'html' => $contract('Contract of service', 'This Contract is made on <b>{date}</b>', $english,
            ['<b>{institution}</b>, of … (“the Client”), of the one part;', '<b>…</b>, of P.O. Box …, registration number … (“the Provider”), of the other part.'],
            ['The Client needs …;', 'The Provider has the skill and the permits to do it, and agrees to do it on the terms of this Contract.'],
            [
                'The services' => ['The Provider shall …', 'The work is done at …, to the standard the Client and the Provider agreed in writing.'],
                'Time' => ['This Contract begins on … and ends on ….', 'It is renewed only in writing, signed by both parties.'],
                'Price and payment' => ['The Client shall pay <b>TZS …</b> (… shillings only) for …', 'The price … VAT. The Client withholds tax where the law requires it.', 'The Client pays within … days of a proper tax invoice.'],
                'Duties of the Provider' => ['The Provider shall do the work with care, on time, and with people who are fit for it.', 'The Provider shall not give the work to another without the written consent of the Client.'],
                'Duties of the Client' => ['The Client shall give the information and the access that the work needs, and pay on time.'],
                'Confidentiality' => ['Neither party shall tell others what it learns about the business or the customers of the other, during this Contract or after it, unless the law requires it.'],
                'Ending the contract' => ['Either party may end this Contract with … days of written notice.', 'If a party breaks this Contract and does not put it right within … days of a written notice, the other may end it at once.', 'Work that was done well before the end is paid for.'],
                'Events beyond control' => ['A party that is stopped by an event beyond its control is not in breach while the event lasts, if it tells the other at once.'],
                'Disputes and law' => ['The parties shall first try to settle a dispute by talking, within … days.', 'This Contract is governed by the laws of the United Republic of Tanzania.'],
                'General' => ['This Contract is the whole agreement between the parties. A change is valid only in writing and signed by both.', 'It is signed in two copies, one for each party.'],
            ], $signs(['<b>For the Client</b><br>{institution}', '<b>For the Provider</b><br>…', '<b>Witness of the Client</b>', '<b>Witness of the Provider</b>'], ['Name', 'Position', 'Signature', 'Date'], 'SIGNATURES'))],
    'employment' => ['kind' => 'document', 'lang' => 'en', 'group' => 'Contracts and quotations', 'name' => 'Contract of employment', 'about' => 'With a new employee', 'title' => 'Contract of employment of …', 'icon' => 'ph-identification-card', 'settings' => $binds,
        'html' => $contract('Contract of employment', 'This Contract is made on <b>{date}</b>', $english,
            ['<b>{institution}</b>, of … (“the Employer”), of the one part;', '<b>…</b>, holder of NIDA number …, of …, telephone … (“the Employee”), of the other part.'],
            ['The Employer needs a …;', 'The Employee accepts the work on the terms of this Contract.'],
            [
                'The work' => ['The Employee is employed as <b>…</b>, and reports to ….', 'The duties are: …', 'The place of work is …. The Employee was recruited at ….'],
                'Time' => ['The employment begins on … and is … (permanent / for a fixed time until …).', 'The first … months are a time of probation.'],
                'Hours' => ['The hours of work are … a week, from … to …, on ….', 'Work beyond these hours is agreed first and paid as the law says.'],
                'Pay' => ['The Employer pays a basic salary of <b>TZS …</b> (… shillings only) a month before tax, on day … of the month.', 'Allowances: …', 'Tax and the contributions that the law requires are taken from the salary.'],
                'Leave' => ['The Employee has 28 consecutive days of paid annual leave in each year of service, and sick, maternity or paternity and compassionate leave as the law says.'],
                'Conduct and confidentiality' => ['The Employee follows the lawful instructions and the policies of the Employer.', 'The Employee does not tell others about the customers or the business of the Employer, during this Contract or after it.'],
                'Ending the employment' => ['Either party may end this Contract for a reason and by the steps the law allows, with … days of written notice.', 'At the end the Employee gives back what belongs to the Employer, and is given a certificate of service.'],
                'Disputes and law' => ['A dispute is first talked over at work, and may then be taken to the Commission for Mediation and Arbitration.', 'This Contract is governed by the laws of the United Republic of Tanzania. A change is valid only in writing and signed by both.'],
            ], $signs(['<b>For the Employer</b><br>{institution}', '<b>The Employee</b><br>…'], ['Name', 'Position', 'Signature', 'Date'], 'SIGNATURES'))],
    'lease' => ['kind' => 'document', 'lang' => 'en', 'group' => 'Contracts and quotations', 'name' => 'Lease of an office', 'about' => 'Renting an office', 'title' => 'Lease of the … office', 'icon' => 'ph-buildings', 'settings' => $binds,
        'html' => $contract('Lease agreement', 'This Lease is made on <b>{date}</b>', $english,
            ['<b>…</b>, of …, telephone … (“the Landlord”), of the one part;', '<b>{institution}</b>, of … (“the Tenant”), of the other part.'],
            ['The Landlord owns the premises at …;', 'The Tenant wishes to rent them as an office, and the Landlord agrees.'],
            [
                'The premises' => ['The Landlord lets to the Tenant … on plot …, … (“the Premises”).', 'The Tenant uses the Premises as an office only.'],
                'Time' => ['The Lease begins on … and ends on ….', 'A party that wishes to renew it says so in writing … months before the end.'],
                'Rent' => ['The rent is <b>TZS …</b> (… shillings only) a month, paid every … months in advance.', 'The Tenant withholds tax on the rent where the law requires it.', 'The rent does not change before …, and then only in writing.'],
                'Duties of the Tenant' => ['The Tenant pays for water and electricity, keeps the Premises clean and repairs the damage it causes.', 'The Tenant does not change the building or let it to others without the written consent of the Landlord.'],
                'Duties of the Landlord' => ['The Landlord keeps the roof, the walls and the main pipes and wires in repair, and pays the taxes of the building.', 'The Landlord leaves the Tenant in peace, and enters only after giving notice.'],
                'Ending the lease' => ['Either party may end this Lease with … months of written notice.', 'The Tenant gives the Premises back in the state they were in, apart from fair wear, and the Landlord returns rent that was paid for the time after.'],
                'Disputes and law' => ['The parties shall first try to settle a dispute by talking.', 'This Lease is governed by the laws of the United Republic of Tanzania. A change is valid only in writing and signed by both.'],
            ], $signs(['<b>The Landlord</b><br>…', '<b>For the Tenant</b><br>{institution}', '<b>Witness of the Landlord</b>', '<b>Witness of the Tenant</b>'], ['Name', 'Signature', 'Date'], 'SIGNATURES'))],
    'quotation' => ['kind' => 'document', 'lang' => 'en', 'group' => 'Contracts and quotations', 'name' => 'Quotation', 'about' => 'Prices offered to a customer', 'title' => 'Quotation for …', 'icon' => 'ph-receipt', 'settings' => $binds,
        'html' => $quotation(['for' => 'Prepared for', 'box' => 'P.O. Box …', 'phone' => 'Telephone …', 'title' => 'QUOTATION', 'no' => 'No.', 'date' => 'Date', 'until' => 'Valid until', 'words' => 'Thank you for asking us. We offer the following at these prices:', 'heads' => ['No.', 'Description', 'Quantity', 'Price each (TZS)', 'Amount (TZS)'], 'sub' => 'Subtotal', 'vat' => 'VAT', 'total' => 'Total', 'in_words' => 'In words', 'terms' => 'TERMS', 'points' => ['Payment: …', 'Delivery: within … days of an order.', 'Guarantee: …', 'The prices hold until the date above. After it, please ask for a new quotation.']])
            .$signs(['<b>For {institution}</b>', '<b>We accept this quotation</b>'], ['Name', 'Signature', 'Date'])],

];
