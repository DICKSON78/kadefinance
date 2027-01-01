<?php

namespace App\Services;

use App\Models\AccountingPeriod;
use App\Models\BankReconciliation;
use App\Models\Coa;
use App\Models\FixedAsset;
use App\Models\Institution;
use App\Models\JournalEntry;
use App\Models\Loan;
use App\Models\LoanProvision;
use App\Models\PayrollSalary;
use App\Models\PrepaidCost;
use App\Models\RecurringEntry;
use App\Models\TillSession;
use Carbon\CarbonImmutable;

/** What has to be done before the books of a month are closed. */
class MonthClosing
{
    public function __construct(private readonly MoneyAccounts $money) {}

    /** @return list<array{what: string, is_done: bool, must: bool, detail: string, link: ?string}> `must`: the period cannot close without it. */
    public function checklist(AccountingPeriod $period, Institution $institution): array
    {
        $end = CarbonImmutable::parse($period->end_date);
        $row = fn (string $what, bool $isDone, string $detail, ?string $route = null, bool $must = false): array => ['what' => $what, 'is_done' => $isDone, 'must' => $must, 'detail' => $isDone ? '' : $detail, 'link' => $route ? route($route) : null];

        $drafts = JournalEntry::where('status', 'Draft')->whereDate('entry_date', '>=', $period->start_date)->whereDate('entry_date', '<=', $end)->count();
        $rows = [
            $row('The last day has passed', $end->lt(today()), 'It ends on '.$end->format('d M Y').'.', must: true),
            $row('No journal waits as a draft', $drafts === 0, $drafts.' drafts carry a date in it. Post or delete them.', 'accounting.journals', true),
        ];

        $moved = Coa::whereIn('id', $this->money->coaIds($institution->id))->where('code', '!=', JournalPoster::CASH)->whereHas('journalLines.journal', fn ($query) => $query->where('status', 'Posted')
            ->whereDate('entry_date', '>=', $period->start_date)->whereDate('entry_date', '<=', $end))->get(['id', 'name']);
        $agreed = BankReconciliation::whereIn('coa_id', $moved->pluck('id'))->where('reconciled', true)->whereDate('ended_at', '>=', $end)->pluck('coa_id');
        $open = $moved->whereNotIn('id', $agreed);
        $rows[] = $row('Bank and phone accounts agree with their statements', $open->isEmpty(), 'Not yet: '.$open->pluck('name')->implode(', ').'.', 'accounting.reconciliation.index');

        $tills = TillSession::whereNull('closed_at')->whereDate('opened_at', '<=', $end)->count();
        $rows[] = $row('Tills of cashiers are counted', $tills === 0, $tills.' are still open.', 'accounting.till');

        $assets = FixedAsset::where('status', 'In use')->get()->sum(fn (FixedAsset $asset) => array_sum($asset->depreciationDue($end->startOfMonth())));
        $rows[] = $row('Wear of assets is in the books', round($assets, 2) <= 0, 'TZS '.number_format($assets).' is not posted yet.', 'accounting.assets');

        $ahead = PrepaidCost::whereNull('stopped_at')->get()->sum(fn (PrepaidCost $cost) => array_sum($cost->due($end->startOfMonth())));
        $rows[] = $row('Costs paid ahead are counted', round($ahead, 2) <= 0, 'TZS '.number_format($ahead).' is not a cost yet.', 'accounting.prepaid');

        $stuck = RecurringEntry::where('is_active', true)->get()->filter(fn (RecurringEntry $entry) => ($day = $entry->nextOn()) && $day <= $end && $day <= today())->count();
        $rows[] = $row('Entries that repeat are written', $stuck === 0, $stuck.' could not be written, or wait for tonight.', 'accounting.repeating');

        $salaries = PayrollSalary::where('payroll_month', '>=', $period->start_date->format('Y-m'))->where('payroll_month', '<=', $end->format('Y-m'))->where('status', 'Draft')->count();
        $rows[] = $row('Salaries are approved', $salaries === 0, $salaries.' are still drafts.', 'payroll.index');

        if (! $institution->isInsurer()) {
            $isPosted = JournalEntry::where('reference_type', 'provision')->where('status', 'Posted')->whereDate('entry_date', $end)->exists()
                || LoanProvision::whereDate('provision_date', $end)->where('status', 'Active')->exists()
                || ! Loan::whereIn('status', ['Disbursed', 'Active'])->whereDate('disbursement_date', '<=', $end)->exists();
            $rows[] = $row('Loan provisions are posted for the last day', $isPosted, 'Post them as of '.$end->format('d M Y').'.', 'accounting.provisions');
        }

        return $rows;
    }

    /** @throws \DomainException when something that must be done is not. */
    public function ensureReady(AccountingPeriod $period, Institution $institution): void
    {
        foreach ($this->checklist($period, $institution) as $row) {
            if ($row['must'] && ! $row['is_done']) {
                throw new \DomainException($period->name.' cannot be closed yet. '.$row['detail']);
            }
        }
    }
}
