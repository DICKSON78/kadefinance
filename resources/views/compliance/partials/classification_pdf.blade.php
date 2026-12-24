<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>BOT Loan Classification Return</title>
    <style>
        body { font-family: 'dejavu sans', sans-serif; font-size: 11px; color: #111827; }
        h2 { margin: 6px 0 2px; font-size: 15px; color: #4E5186; text-align: center; }
        .center { text-align: center; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { border: 1px solid #d1d5db; padding: 6px 8px; }
        th { background: #f3f4f6; text-align: left; }
        .r { text-align: right; }
        .tot td { background: #f9fafb; font-weight: bold; }
        .note { margin-top: 12px; font-size: 9.5px; color: #4b5563; }
    </style>
</head>
<body>
    @include('compliance.partials.letterhead')
    <h2>LOAN CLASSIFICATION &amp; PROVISIONING RETURN</h2>
    <p class="center" style="margin:0;">(Bank of Tanzania – Microfinance Regulations, 2019)</p>

    <table>
        <thead>
            <tr>
                <th>Classification</th>
                <th class="r">Number of Loans</th>
                <th class="r">Outstanding (TZS)</th>
                <th class="r">Provision Rate</th>
                <th class="r">Provision Amount (TZS)</th>
                <th class="r">Net of Provision (TZS)</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($return['rows'] as $row)
            <tr class="{{ $row[0] === 'TOTAL' ? 'tot' : '' }}">
                <td>{{ $row[0] }}</td>
                <td class="r">{{ $row[1] }}</td>
                <td class="r">{{ $row[2] }}</td>
                <td class="r">{{ $row[3] }}</td>
                <td class="r">{{ $row[4] }}</td>
                <td class="r">{{ $row[5] }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>

    <p class="note">
        NPL Ratio ({{ $return['nplFrom'] }} and worse): {{ number_format($return['nplRatio'] * 100, 2) }}% &nbsp;|&nbsp;
        Non-performing loans: TZS {{ number_format($return['npl']) }} &nbsp;|&nbsp;
        Generated: {{ now()->format('d F Y H:i') }}
    </p>
    <p class="note">
        Certified correct and in accordance with the books of {{ $institution?->name ?? 'the Institution' }}.
    </p>
</body>
</html>