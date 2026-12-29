<?php

namespace App\Services;

use App\Models\Client;
use App\Models\CreditLine;
use App\Models\Institution;
use App\Models\Loan;
use App\Models\LoanAdjustment;
use App\Models\LoanRepayment;
use App\Models\SavingsAccount;
use App\Models\SavingsTransaction;
use App\Models\ShareAccount;
use App\Models\ShareMovement;
use Carbon\CarbonImmutable;
use Dompdf\Dompdf;
use Illuminate\Support\Collection;

/** What a client owes and has with us, and every movement between two dates. */
class ClientStatement
{
    /** @return array{client: Client, institution: Institution|null, from: CarbonImmutable, to: CarbonImmutable, loans: Collection<int, array<string, mixed>>, savings: Collection<int, array<string, mixed>>, deposits: Collection<int, array{name: string, amount: float, ends: string}>} */
    public function of(Client $client, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $loans = $client->loans()->with(['product', 'schedules', 'repayments' => fn ($query) => $query->whereNull('reversed_at')->orderBy('payment_date')->orderBy('id'), 'adjustments', 'restructures'])
            ->whereNotNull('disbursement_date')->whereDate('disbursement_date', '<=', $to->toDateString())->whereIn('status', ['Disbursed', 'Active', 'Paid', 'Written_Off'])
            // A loan that ended before the first day has nothing to tell.
            ->where(fn ($query) => $query->whereNull('closed_date')->orWhereDate('closed_date', '>=', $from->toDateString()))->orderBy('disbursement_date')->get();

        return [
            'client' => $client, 'institution' => $client->institution, 'from' => $from, 'to' => $to,
            'loans' => $loans->map(fn (Loan $loan) => $this->loan($loan, $from, $to)),
            'shares' => ShareAccount::with('product')->where('client_id', $client->id)->get()->map(fn (ShareAccount $account): array => $this->shares($account, $from, $to))->filter(fn (array $row) => $row['lines']->isNotEmpty() || $row['closing'] > 0)->values(),
            'lines' => CreditLine::with(['product', 'loans.schedules', 'loans.payouts'])->where('client_id', $client->id)->where('status', CreditLine::OPEN)->get(),
            'savings' => $client->savingsAccounts()->with('product')->orderBy('id')->get()->map(fn (SavingsAccount $account) => $this->savings($account, $from, $to)),
            'deposits' => $client->fixedDeposits()->where('status', 'Active')->get()->map(fn ($deposit) => ['name' => 'Fixed deposit '.$deposit->deposit_no, 'amount' => (float) $deposit->principal_amount, 'ends' => $deposit->maturity_date->format('d M Y')])
                ->concat($client->recurringDeposits()->where('status', 'Active')->get()->map(fn ($deposit) => ['name' => 'Recurring deposit '.$deposit->deposit_no, 'amount' => (float) $deposit->balance, 'ends' => $deposit->maturity_date->format('d M Y')])),
        ];
    }

    public function pdf(Client $client, CarbonImmutable $from, CarbonImmutable $to): string
    {
        $dompdf = new Dompdf(['isRemoteEnabled' => false, 'defaultFont' => 'dejavu sans']);
        $dompdf->loadHtml(view('clients.statement_pdf', $this->of($client, $from, $to))->render());
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        return (string) $dompdf->output();
    }

    /** @return array<string, mixed> The principal after every movement, counted back from what is owed now. */
    private function loan(Loan $loan, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $forgiven = $loan->restructures->filter(fn ($row) => $row->approved_at && $row->arrears_forgiven > 0);
        $changes = $loan->adjustments->filter(fn (LoanAdjustment $row) => ! $row->cancelled_at && (float) $row->principal_change != 0);
        $left = $loan->schedules->isEmpty() ? $loan->outstanding_principal : (float) $loan->schedules->sum(fn ($row) => $row->principal - $row->paid_principal);
        $first = round($left + $loan->repayments->sum('principal') + $forgiven->sum('arrears_forgiven') - $changes->sum('principal_change'), 2);

        $lines = collect([['on' => $loan->disbursement_date, 'what' => 'Loan paid out', 'change' => $first, 'paid' => null]])
            ->concat($changes->map(fn (LoanAdjustment $row) => ['on' => $row->happened_on, 'what' => LoanAdjustment::NAMES[$row->kind], 'change' => (float) $row->principal_change, 'paid' => null]))
            ->concat($forgiven->map(fn ($row) => ['on' => $row->approved_at, 'what' => 'Forgiven with new terms', 'change' => -(float) $row->arrears_forgiven, 'paid' => null]))
            ->concat($loan->repayments->map(fn (LoanRepayment $row) => ['on' => $row->payment_date, 'what' => 'Payment '.$row->payment_no, 'change' => -(float) $row->principal, 'paid' => (float) $row->amount, 'interest' => (float) $row->interest, 'other' => (float) $row->fees + (float) $row->penalty]))
            ->sortBy(fn (array $row) => $row['on']->toDateString())->values();
        $balance = 0.0;
        $lines = $lines->map(function (array $row) use (&$balance): array {
            return $row + ['balance' => $balance = round($balance + $row['change'], 2)];
        });
        $day = fn (array $row): string => $row['on']->toDateString();
        $late = $loan->schedules->filter(fn ($row) => $row->balance > 0 && $row->due_date?->lt(today()));

        return [
            'loan' => $loan,
            'opening' => (float) ($lines->filter(fn (array $row) => $day($row) < $from->toDateString())->last()['balance'] ?? 0),
            'lines' => $lines->filter(fn (array $row) => $day($row) >= $from->toDateString() && $day($row) <= $to->toDateString())->values(),
            'closing' => (float) ($lines->filter(fn (array $row) => $day($row) <= $to->toDateString())->last()['balance'] ?? 0),
            'owedNow' => $loan->isActive() ? $loan->outstanding_balance : 0.0,
            'late' => $loan->isActive() ? (float) $late->sum('balance') : 0.0,
            'next' => $loan->isActive() ? $loan->schedules->filter(fn ($row) => $row->balance > 0 && $row->due_date?->gte(today()))->sortBy('due_date')->first() : null,
        ];
    }

    /** @return array<string, mixed> Shares bought and given back; those that were reversed never counted. */
    private function shares(ShareAccount $account, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $all = $account->movements()->whereNull('reversed_at')->whereDate('moved_on', '<=', $to->toDateString())->orderBy('moved_on')->orderBy('id')->get();
        $count = fn (Collection $rows): int => (int) $rows->sum(fn (ShareMovement $row) => $row->type === ShareMovement::BUY ? $row->shares : -$row->shares);
        [$before, $lines] = $all->partition(fn (ShareMovement $row) => $row->moved_on->lt($from));

        return ['account' => $account, 'opening' => $count($before), 'lines' => $lines->values(), 'closing' => $count($all)];
    }

    /** @return array<string, mixed> */
    private function savings(SavingsAccount $account, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $before = SavingsTransaction::where('savings_account_id', $account->id)->whereDate('created_at', '<', $from->toDateString())->latest('id')->first();
        $lines = SavingsTransaction::where('savings_account_id', $account->id)->whereDate('created_at', '>=', $from->toDateString())->whereDate('created_at', '<=', $to->toDateString())->orderBy('id')->get();

        return [
            'account' => $account, 'lines' => $lines,
            'opening' => (float) ($before?->balance_after ?? $lines->first()?->balance_before ?? $account->balance),
            'closing' => (float) ($lines->last()?->balance_after ?? $before?->balance_after ?? $account->balance),
        ];
    }
}
