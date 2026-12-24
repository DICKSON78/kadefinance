<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>BOT Statistical Return</title>
    <style>
        body { font-family: 'dejavu sans', sans-serif; font-size: 11px; color: #111827; }
        h2 { margin: 6px 0 2px; font-size: 15px; color: #2F5D5B; text-align: center; }
        .center { text-align: center; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { border: 1px solid #d1d5db; padding: 6px 8px; }
        th { background: #f3f4f6; text-align: left; }
        .r { text-align: right; }
        tbody tr:nth-child(even) td { background: #f9fafb; }
        .note { margin-top: 12px; font-size: 9.5px; color: #4b5563; }
    </style>
</head>
<body>
    @include('compliance.partials.letterhead')
    <h2>QUARTERLY STATISTICAL RETURN</h2>
    <p class="center" style="margin:0;">Period: {{ \Carbon\Carbon::parse($data['periodStart'])->format('M Y') }} – {{ \Carbon\Carbon::parse($data['periodEnd'])->format('M Y') }} ({{ $qtr }} {{ $year }})</p>

    <table>
        <tbody>
            @foreach ($data['metrics'] as $label => $value)
            <tr>
                <td>{{ $label }}</td>
                <td class="r">{{ $value }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>

    <p class="note">Generated: {{ now()->format('d F Y H:i') }} — Submitted under the Bank of Tanzania (Financial Consumer Protection and Microfinance) Regulations.</p>
</body>
</html>