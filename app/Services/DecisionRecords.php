<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Collateral;
use App\Models\Guarantor;
use App\Models\Loan;
use App\Models\LoanDecision;
use App\Models\LoanGuarantee;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Keeps what a decision on a loan was based on. Income, debts, collateral and rules change afterwards;
 * an auditor has to see them as they were on the day somebody said yes or no.
 */
class DecisionRecords
{
    public function __construct(private readonly LendingLimits $limits, private readonly CollateralCover $cover, private readonly CreditScoringService $scoring, private readonly DecisionRules $rules) {}

    /** Called inside the transaction of the decision: without its record, no decision stands. */
    public function keep(Loan $loan, string $outcome, ?User $by, ?string $note = null): LoanDecision
    {
        $loan = Loan::withoutGlobalScopes()->findOrFail($loan->id)->load(['product', 'client', 'coBorrowers', 'schedules', 'guarantor1', 'guarantor2', 'guarantees.account.client', 'guarantees.deposit.client', 'refinances', 'creditLine', 'loanOfficer', 'branch', 'sector']);
        $amount = (float) ($loan->approved_amount ?? $loan->applied_amount);

        $decision = new LoanDecision([
            'institution_id' => $loan->institution_id, 'loan_id' => $loan->id, 'outcome' => $outcome, 'amount' => $amount, 'note' => $note,
            'decided_by' => $by?->id, 'decided_by_name' => $by?->name ?? 'System', 'decided_as' => $by ? Str::limit($by->roles->pluck('name')->implode(', ') ?: (string) $by->account_type, 250, '') : null,
            'facts' => json_encode($this->facts($loan, $amount, $by), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), 'decided_at' => now()->startOfSecond(),
        ]);
        $decision->seal = $decision->fingerprint();
        $decision->save();

        return $decision;
    }

    /** @return array{groups: array<string, list<array{0: string, 1: string}>>, rules: list<array<string, string>>, score: array<string, mixed>, warnings: list<string>} */
    private function facts(Loan $loan, float $amount, ?User $by): array
    {
        $client = $loan->client;
        $score = $client ? $this->scoring->assess($client, $loan) : null;

        return [
            'groups' => array_filter(array_map(fn (array $rows): array => $this->said($rows), [
                'Loan' => $this->loan($loan, $amount),
                'Borrower' => $client ? $this->person($client) : [],
                'Money each month' => $this->month($loan),
                'Debts and record with us' => $client ? $this->record($client, $loan) : [],
                'Credit bureau' => $client ? $this->bureau($client) : [],
                'Security' => $this->security($loan, $amount),
                'Borrows together with' => $loan->coBorrowers->map(fn (Client $person): array => [$person->full_name, $person->client_no.', keeps '.$this->money((float) $person->monthly_income - (float) $person->monthly_expenses).' a month'])->all(),
                'Who decided' => $this->who($loan, $by),
            ])),
            'rules' => $client ? $this->rules->ledger($loan, $amount) : [],
            'score' => $score ? ['score' => $score['score'], 'rating' => str_replace('_', ' ', $score['rating']), 'advice' => $score['recommendation'], 'flags' => $score['flags'],
                'parts' => array_map(fn (array $part): array => ['label' => $part['label'], 'points' => $part['points'] === null ? 'Not known' : $part['points'].' of '.$part['max'], 'detail' => $part['detail']], $score['factors'])] : [],
            'warnings' => $client ? $this->limits->problems($loan, $amount) : [],
        ];
    }

    /** @return list<array{0: string, 1: ?string}> */
    private function loan(Loan $loan, float $amount): array
    {
        $rows = $loan->schedules;

        return [
            ['Product', $loan->product?->name], ['Amount asked for', $this->money((float) $loan->applied_amount)], ['Amount decided on', $this->money($amount)],
            ['Length', $loan->tenor.' '.($loan->tenor_unit ?: 'months')], ['Interest', $loan->rate_description], ['If paid late', $loan->penalty_description], ['Kept for fees', $this->money($loan->deductions())],
            ['Installments', $rows->isEmpty() ? null : (string) $rows->count()], ['Largest installment', $rows->isEmpty() ? null : $this->money((float) $rows->max('total'))], ['To pay back in all', $rows->isEmpty() ? null : $this->money((float) $rows->sum('total'))],
            ['Purpose', $loan->purpose], ['Business sector', $loan->sector?->name], ['How it will be repaid', $loan->repayment_source], ['Clears the loan', $loan->refinances?->loan_no], ['Under the line', $loan->creditLine?->line_no],
            ['Branch', $loan->branch?->name], ['Loan officer', $loan->loanOfficer?->name],
        ];
    }

    /** @return list<array{0: string, 1: ?string}> */
    private function person(Client $client): array
    {
        $check = $client->checks()->first();

        return [
            ['Name', $client->full_name], ['Number', $client->client_no], ['Phone', $client->phone], ['ID', trim(($client->id_type ? str_replace('_', ' ', $client->id_type).' ' : '').$client->id_number)],
            ['Age', $client->date_of_birth ? $client->date_of_birth->age.' years' : null], ['Occupation', $client->occupation], ['Employer', $client->employer], ['People who depend on them', $client->dependents === null ? null : (string) $client->dependents],
            ['Holds a public office', $client->is_pep ? 'Yes' : 'No'], ['Client since', $client->created_at?->format('d M Y')],
            ['Identity check', $check ? ($check->passed ? 'Passed' : 'Not proved').' on '.$check->checked_on->format('d M Y').', risk '.strtolower($check->risk) : 'Never done'],
        ];
    }

    /** @return list<array{0: string, 1: ?string}> */
    private function month(Loan $loan): array
    {
        if ($loan->monthly_income === null) {
            // The score then goes by what is on the file of the client.
            $file = $loan->client;

            return [['Income', 'Was not asked on this application'], ['Income on the file', $file?->monthly_income === null ? null : $this->money((float) $file->monthly_income)], ['Living costs on the file', $file?->monthly_expenses === null ? null : $this->money((float) $file->monthly_expenses)]];
        }
        $share = $loan->installmentShare();
        $most = (float) $loan->product?->max_installment_share;

        return [
            ['Income', $this->money((float) $loan->monthly_income)], ['Living costs', $this->money((float) $loan->monthly_expenses)], ['Installments elsewhere', $this->money((float) $loan->other_installments)],
            ['Added by those who borrow together', $loan->coBorrowers->isEmpty() ? null : $this->money($loan->coBorrowersCapacity())], ['Left each month', $this->money((float) $loan->monthlyCapacity())],
            ['This loan takes each month', $this->money($loan->monthlyInstallment())], ['Share of what is left', $share >= 999 ? 'More than is left' : $share.'%'], ['Largest share the product allows', $most > 0 ? $most.'%' : null],
        ];
    }

    /** @return list<array{0: string, 1: ?string}> */
    private function record(Client $client, Loan $loan): array
    {
        $loans = Loan::withoutGlobalScopes()->with('schedules')->where('client_id', $client->id)->whereKeyNot($loan->id)->get();
        $running = $loans->whereIn('status', ['Disbursed', 'Active']);
        $limit = $this->limits->limitOf($client);
        $groups = $client->vicobaDebts();

        return [
            ['Owed to savings groups', $groups['owed'] > 0 ? $this->money($groups['owed']).' ('.implode(', ', $groups['groups']).')'.($groups['late'] > 0 ? ', late with '.$this->money($groups['late']) : '') : ($groups['isHidden'] ? 'A member of a group, who did not sign that its loans may be shown' : 'Nothing')],
            ['Owed on other loans', $this->money($this->limits->owedBy($client, $loan))], ['Most they may owe', $limit === null ? 'No limit is set' : $this->money($limit)],
            ['Other loans running', $running->isEmpty() ? 'None' : $running->count().': '.$running->pluck('loan_no')->implode(', ')], ['Days late now', (string) (int) $running->max(fn (Loan $one) => $one->daysOverdue())],
            ['Loans repaid before', (string) $loans->where('status', 'Paid')->count()], ['Loans written off', (string) $loans->where('status', 'Written_Off')->count()],
            ['Savings with us', $this->money((float) $client->savingsAccounts()->where('status', 'Active')->sum('balance'))],
        ];
    }

    /** @return list<array{0: string, 1: ?string}> */
    private function bureau(Client $client): array
    {
        $report = $client->bureauReports()->first();

        return $report ? [
            ['Report', trim($report->bureau.' '.$report->reference).', '.$report->reported_on->format('d M Y')], ['Score', $report->score === null ? null : (string) $report->score], ['Open loans', $report->open_loans === null ? null : (string) $report->open_loans],
            ['Owed in all', $report->total_debt === null ? null : $this->money((float) $report->total_debt)], ['Late', $report->late_amount === null ? null : $this->money((float) $report->late_amount)],
            ['Most days late', $report->worst_days_late === null ? null : (string) $report->worst_days_late], ['Loans never repaid', $report->defaults === null ? null : (string) $report->defaults],
        ] : [['Report', 'None on file']];
    }

    /** @return list<array{0: string, 1: ?string}> */
    private function security(Loan $loan, float $amount): array
    {
        $needed = $this->cover->required($loan, $amount);

        return [
            ...collect([$loan->guarantor1, $loan->guarantor2])->filter()->map(fn (Guarantor $person): array => ['Guarantor', implode(', ', array_filter([$person->full_name, $person->relationship, $person->phone, $person->occupation, $person->monthly_income ? 'earns '.$this->money((float) $person->monthly_income).' a month' : null]))])->all(),
            ...$this->cover->items($loan)->map(fn (Collateral $item): array => [$item->type?->name ?? 'Collateral', $item->description.', worth '.$this->money((float) $item->value).($item->valuation_date ? ' on '.$item->valuation_date->format('d M Y') : '').', counts for '.$this->money($this->cover->lendable($item))])->all(),
            ...$loan->guarantees->whereNull('released_at')->map(fn (LoanGuarantee $held): array => ['Savings held', $this->money((float) $held->amount).' of '.$held->owner()?->full_name.', '.$held->place()])->all(),
            ['Collateral counts for', $this->money($this->cover->cover($loan))], ['Collateral needed', $needed > 0 ? $this->money($needed) : 'None'], ['Written on the application', $loan->collateral_details],
        ];
    }

    /** @return list<array{0: string, 1: ?string}> */
    private function who(Loan $loan, ?User $by): array
    {
        $signed = app(Signings::class)->current('loan', $loan)?->signatures ?? collect();

        return [
            ['Could approve up to', $by?->approval_limit === null ? 'No limit' : $this->money((float) $by->approval_limit)],
            ...$signed->map(fn ($one): array => ['Signed by', $one->name.($one->title ? ', '.$one->title : '').', '.$one->signed_at->format('d M Y, H:i')])->all(),
        ];
    }

    /**
     * What nobody wrote down is left out.
     *
     * @param  array<int, array{0: string, 1: ?string}>  $rows
     * @return list<array{0: string, 1: string}>
     */
    private function said(array $rows): array
    {
        return array_values(array_filter($rows, fn (array $row): bool => filled($row[1])));
    }

    private function money(float $amount): string
    {
        return 'TZS '.number_format($amount);
    }
}
