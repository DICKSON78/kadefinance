{{-- The body of a statement, for the screen and for the PDF. --}}
@php $n = fn ($amount) => number_format((float) $amount, 2); @endphp
@foreach($loans as $row)
    <h3>Loan {{ $row['loan']->loan_no }}, {{ $row['loan']->product?->name }}</h3>
    <table class="lines">
        <thead><tr><th>Date</th><th>What</th><th class="num">Paid</th><th class="num">Interest</th><th class="num">Fees and penalty</th><th class="num">Principal</th><th class="num">Principal left</th></tr></thead>
        <tbody>
            <tr><td>{{ $from->format('d M Y') }}</td><td>At the start</td><td></td><td></td><td></td><td></td><td class="num">{{ $n($row['opening']) }}</td></tr>
            @foreach($row['lines'] as $line)<tr><td>{{ $line['on']->format('d M Y') }}</td><td>{{ $line['what'] }}</td><td class="num">{{ $line['paid'] === null ? '' : $n($line['paid']) }}</td><td class="num">{{ isset($line['interest']) ? $n($line['interest']) : '' }}</td><td class="num">{{ isset($line['other']) ? $n($line['other']) : '' }}</td><td class="num">{{ $n($line['change']) }}</td><td class="num">{{ $n($line['balance']) }}</td></tr>@endforeach
            <tr class="total"><td>{{ $to->format('d M Y') }}</td><td>At the end</td><td class="num">{{ $n($row['lines']->sum('paid')) }}</td><td></td><td></td><td></td><td class="num">{{ $n($row['closing']) }}</td></tr>
        </tbody>
    </table>
    @if($row['owedNow'] > 0)<p>Owed today with interest: TZS {{ $n($row['owedNow']) }}.@if($row['late'] > 0) Late: TZS {{ $n($row['late']) }}.@endif @if($row['next']) Next installment: TZS {{ $n($row['next']->balance) }} on {{ $row['next']->due_date->format('d M Y') }}.@endif</p>@endif
@endforeach
@foreach($savings as $row)
    <h3>Savings {{ $row['account']->account_no }}, {{ $row['account']->product?->name }}</h3>
    <table class="lines">
        <thead><tr><th>Date</th><th>What</th><th class="num">In</th><th class="num">Out</th><th class="num">Balance</th></tr></thead>
        <tbody>
            <tr><td>{{ $from->format('d M Y') }}</td><td>At the start</td><td></td><td></td><td class="num">{{ $n($row['opening']) }}</td></tr>
            @foreach($row['lines'] as $line)@php $change = $line->balance_after - $line->balance_before; @endphp<tr><td>{{ $line->created_at->format('d M Y') }}</td><td>{{ $line->description ?: $line->name() }}</td><td class="num">{{ $change > 0 ? $n($change) : '' }}</td><td class="num">{{ $change < 0 ? $n(-$change) : '' }}</td><td class="num">{{ $n($line->balance_after) }}</td></tr>@endforeach
            <tr class="total"><td>{{ $to->format('d M Y') }}</td><td>At the end</td><td></td><td></td><td class="num">{{ $n($row['closing']) }}</td></tr>
        </tbody>
    </table>
@endforeach
@foreach($shares as $row)
    <h3>Shares {{ $row['account']->account_no }}, {{ $row['account']->product?->name }}</h3>
    <table class="lines">
        <thead><tr><th>Date</th><th>What</th><th class="num">Shares</th><th class="num">Price</th><th class="num">Amount</th></tr></thead>
        <tbody>
            <tr><td>{{ $from->format('d M Y') }}</td><td>At the start</td><td class="num">{{ number_format($row['opening']) }}</td><td></td><td></td></tr>
            @foreach($row['lines'] as $line)<tr><td>{{ $line->moved_on->format('d M Y') }}</td><td>{{ $line->type === \App\Models\ShareMovement::BUY ? 'Bought' : 'Given back' }}</td><td class="num">{{ $line->type === \App\Models\ShareMovement::BUY ? '' : '-' }}{{ number_format($line->shares) }}</td><td class="num">{{ $n($line->price) }}</td><td class="num">{{ $n($line->amount) }}</td></tr>@endforeach
            <tr class="total"><td>{{ $to->format('d M Y') }}</td><td>At the end</td><td class="num">{{ number_format($row['closing']) }}</td><td></td><td></td></tr>
        </tbody>
    </table>
@endforeach
@if($lines->isNotEmpty())
    <h3>Credit lines today</h3>
    <table class="lines"><thead><tr><th>Line</th><th>Ends on</th><th class="num">Limit</th><th class="num">Taken</th><th class="num">Left</th></tr></thead><tbody>@foreach($lines as $line)<tr><td>{{ $line->line_no }}, {{ $line->product?->name }}</td><td>{{ $line->ends_on->format('d M Y') }}</td><td class="num">{{ $n($line->limit_amount) }}</td><td class="num">{{ $n($line->used()) }}</td><td class="num">{{ $n($line->left()) }}</td></tr>@endforeach</tbody></table>
@endif
@if($deposits->isNotEmpty())
    <h3>Deposits</h3>
    <table class="lines"><thead><tr><th>Deposit</th><th>Ends on</th><th class="num">Amount</th></tr></thead><tbody>@foreach($deposits as $deposit)<tr><td>{{ $deposit['name'] }}</td><td>{{ $deposit['ends'] }}</td><td class="num">{{ $n($deposit['amount']) }}</td></tr>@endforeach</tbody></table>
@endif
@if($loans->isEmpty() && $savings->isEmpty() && $deposits->isEmpty() && $shares->isEmpty() && $lines->isEmpty())<p>No loan, savings, shares or deposit between these dates.</p>@endif
