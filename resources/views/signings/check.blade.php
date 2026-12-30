<!DOCTYPE html>
<html translate="no" lang="en"><head><meta name="google" content="notranslate"><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@phosphor-icons/web@2.1.1/src/regular/style.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@phosphor-icons/web@2.1.1/src/fill/style.css"><title>Check a paper - FedhaDesk</title>@vite(['resources/css/app.css', 'resources/js/app.js'])</head>
<body class="ltr-check"><main class="card"><h1 class="text-xl font-semibold">Check a paper</h1><p class="text-sm text-gray-600 mt-1">Write the code that stands under the signatures.</p>
    <form data-manual method="GET" action="{{ route('signings.check') }}" class="flex gap-2 mt-5"><input name="code" value="{{ $code ? implode('-', str_split($code, 4)) : '' }}" class="kade-input uppercase" placeholder="ABCD-EFGH-IJKL-MNOP" maxlength="24" aria-label="Code" required><button type="submit" class="kade-btn kade-btn-primary">Check</button></form>
    @if($answer === 'true')<div class="ltr-answer is-true"><i class="ph-fill ph-seal-check"></i><div><b>These signatures are true.</b><p>Compare these lines with the paper.</p></div></div>
    @elseif($answer === 'changed')<div class="ltr-answer is-false"><i class="ph-fill ph-warning-circle"></i><div><b>It was signed, but changed since then.</b><p>Ask {{ $signing->institution->name }} for a new paper.</p></div></div>
    @elseif($answer === 'cancelled')<div class="ltr-answer is-false"><i class="ph-fill ph-prohibit"></i><div><b>These signatures were taken back.</b><p>The paper does not count any more. Ask {{ $signing->institution->name }}.</p></div></div>
    @elseif($answer)<div class="ltr-answer is-false"><i class="ph-fill ph-warning-circle"></i><div><b>We do not know this paper.</b><p>Read the code again. If it is right, do not trust the paper.</p></div></div>@endif
    @if($signing)<dl class="ltr-facts mt-5 text-sm"><dt>From</dt><dd>{{ $signing->institution->name }}</dd><dt>Paper</dt><dd>{{ ['loan' => 'Loan agreement', 'payroll' => 'Salaries of a month', 'bot' => 'Return to the Bank of Tanzania', 'approval' => 'Approval'][$signing->kind] }}</dd>@if($number)<dt>Number</dt><dd>{{ $number }}</dd>@endif
        @foreach($signing->signatures as $one)<dt>{{ $signing->plan()[$one->step - 1][0] }}</dt><dd>{{ $one->name }}{{ $one->title ? ', '.$one->title : '' }}, {{ $one->signed_at->format('d M Y') }}</dd>@endforeach</dl>@endif</main></body></html>
