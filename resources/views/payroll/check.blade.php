<!DOCTYPE html>
<html translate="no" lang="en"><head><meta name="color-scheme" content="only light"><meta name="google" content="notranslate"><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@phosphor-icons/web@2.1.1/src/regular/style.css" integrity="sha384-6p9AefaqUhEVheRlj1mpAkbngHXy9mbYMrIdcIt4Jlc9lOLIablJq3bBsLOjGwZ7" crossorigin="anonymous">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@phosphor-icons/web@2.1.1/src/fill/style.css" integrity="sha384-pPVoXE8ft+zxKtxIDDI7SfTK6y95NHm4qa+hKEg/hs8VkjW5IP+9/dGOPCbDpUPl" crossorigin="anonymous"><title>Check a payslip - FedhaDesk</title>@vite(['resources/css/app.css', 'resources/js/app.js'])</head>
<body class="ltr-check"><main class="card"><h1 class="text-xl font-semibold">Check a payslip</h1><p class="text-sm text-gray-600 mt-1">Scan the QR code of the payslip with the camera of a phone, or write its number.</p>
    <form data-manual method="GET" action="{{ route('payslips.check') }}" class="flex gap-2 mt-5"><input name="code" value="{{ $code ? implode(' ', str_split($code, 4)) : '' }}" class="kade-input tabular-nums" placeholder="1234 5678 9012 3456" maxlength="24" inputmode="numeric" aria-label="Number in the barcode" autofocus required><button type="submit" class="kade-btn kade-btn-primary">Check</button></form>
    @if($salary)
        <div class="ltr-answer is-true"><i class="ph-fill ph-seal-check"></i><div><b>This payslip is true.</b><p>Compare these lines with the paper. They must say the same.</p></div></div>
        <dl class="ltr-facts mt-5 text-sm">@foreach(['Employer' => $office, 'Employee' => $employee?->full_name, 'Number' => $employee?->emp_no, 'Month' => \Carbon\Carbon::createFromFormat('!Y-m', $salary->payroll_month)->format('F Y'), 'Gross pay' => 'TZS '.number_format((float) $salary->gross_pay, 2), 'Net pay' => 'TZS '.number_format((float) $salary->net_pay, 2), 'Paid' => $salary->payment_date?->format('d M Y') ?? 'Approved, not paid yet'] as $label => $value)<dt>{{ $label }}</dt><dd>{{ $value ?: '—' }}</dd>@endforeach</dl>
    @elseif($code)
        <div class="ltr-answer is-false"><i class="ph-fill ph-warning-circle"></i><div><b>We do not know this payslip.</b><p>Read the number again. If it is right, the salary was taken back or was never approved, so do not trust the paper.</p></div></div>
    @endif</main></body></html>
