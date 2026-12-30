<!DOCTYPE html>
<html translate="no" lang="en">
<head><meta name="color-scheme" content="only light"><meta name="google" content="notranslate">
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
    <title>Check a certificate - FedhaDesk</title>
    <link rel="icon" href="{{ asset('images/mark.svg') }}"><link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@phosphor-icons/web@2.1.1/src/fill/style.css" integrity="sha384-pPVoXE8ft+zxKtxIDDI7SfTK6y95NHm4qa+hKEg/hs8VkjW5IP+9/dGOPCbDpUPl" crossorigin="anonymous">
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-[#F0F1F7] flex items-center justify-center p-4">
<main class="card w-full max-w-md p-6">
    <p class="flex items-center gap-2 font-semibold"><img src="{{ asset('images/mark.svg') }}" alt="" class="w-8 h-8"> FedhaDesk</p>
    @php [$icon, $tone, $title] = ! $certificate ? ['ph-x-circle', 'text-red-700', 'No such certificate'] : ($fault ? ['ph-warning-circle', 'text-amber-700', 'No longer in force'] : ['ph-seal-check', 'text-[#2F5D5B]', 'This certificate is real']); @endphp
    <h1 class="flex items-center gap-2.5 text-xl font-semibold mt-6"><i class="ph-fill {{ $icon }} {{ $tone }} text-3xl"></i> {{ $title }}</h1>
    @if(! $certificate)
        <p class="text-gray-600 mt-2">FedhaDesk did not give a certificate with this code. Ask the one who showed it to you for the office that gave it.</p>
    @else
        <p class="text-gray-600 mt-2">{{ $fault ?? 'Compare the paper with what is written here. They must say the same.' }}</p>
        @php $about = $certificate->details; $isShares = $certificate->member_id !== null; @endphp
        <dl class="mt-5 divide-y divide-gray-200 border-y border-gray-200 text-sm">
            @foreach(array_filter([
                'Certificate' => ($isShares ? 'Shares' : 'Recognition').', '.$certificate->number, 'Presented to' => $about['name'], 'Group' => $about['group'] ?? null,
                'Shares' => $isShares ? number_format($about['shares']).', worth TZS '.number_format($about['share_capital']) : null,
                'Registration' => $about['registration_no'] ?? null, 'Given by' => 'FedhaDesk', 'Date of issue' => $certificate->issued_on->format('d M Y'),
            ]) as $label => $value)<div class="flex justify-between gap-4 py-2.5"><dt class="text-gray-600">{{ $label }}</dt><dd class="font-medium text-right">{{ $value }}</dd></div>@endforeach
        </dl>
    @endif
</main>
</body>
</html>
