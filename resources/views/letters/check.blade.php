<!DOCTYPE html>
<html translate="no" lang="en"><head><meta name="google" content="notranslate"><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@phosphor-icons/web@2.1.1/src/regular/style.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@phosphor-icons/web@2.1.1/src/fill/style.css"><title>Check a letter - FedhaDesk</title>@vite(['resources/css/app.css', 'resources/js/app.js'])</head>
<body class="ltr-check"><main class="card"><h1 class="text-xl font-semibold">Check a letter</h1><p class="text-sm text-gray-600 mt-1">Write the code from the bottom of the letter.</p>
    <form data-manual method="GET" class="flex gap-2 mt-5"><input name="code" value="{{ $code ? implode('-', str_split($code, 4)) : '' }}" class="kade-input uppercase" placeholder="ABCD-EFGH-IJKL" maxlength="20" aria-label="Code" required><button type="submit" class="kade-btn kade-btn-primary">Check</button></form>
    @if($letter && $isTrue && $letter->isSigned())<div class="ltr-answer is-true"><i class="ph-fill ph-seal-check"></i><div><b>This letter is true.</b><p>Compare these lines with the paper.</p></div></div>
    @elseif($letter && $isTrue)<div class="ltr-answer is-false"><i class="ph-fill ph-prohibit"></i><div><b>This letter was cancelled.</b><p>It does not count any more. Ask {{ $letter->institution->name }}.</p></div></div>
    @elseif($code)<div class="ltr-answer is-false"><i class="ph-fill ph-warning-circle"></i><div><b>We do not know this letter.</b><p>Read the code again. If it is right, do not trust the paper.</p></div></div>@endif
    @if($letter && $isTrue)<dl class="ltr-facts mt-5 text-sm"><dt>From</dt><dd>{{ $letter->institution->name }}</dd><dt>Number</dt><dd>{{ $letter->letter_no }}</dd><dt>To</dt><dd>{{ $letter->receiver() }}</dd><dt>Subject</dt><dd>{{ $letter->subject }}</dd><dt>Signed by</dt><dd>{{ $letter->signer_name }}{{ $letter->signer_title ? ', '.$letter->signer_title : '' }}</dd><dt>On</dt><dd>{{ $letter->signed_at->format('d M Y') }}</dd></dl>@endif</main></body></html>
