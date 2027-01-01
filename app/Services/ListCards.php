<?php

namespace App\Services;

use App\Models\ApprovalRequest;
use App\Models\AuditLog;
use App\Models\BillingInvoice;
use App\Models\ClientMove;
use App\Models\Dividend;
use App\Models\DividendLine;
use App\Models\Document;
use App\Models\Group;
use App\Models\Guarantor;
use App\Models\Institution;
use App\Models\Insurance\Intermediary;
use App\Models\JournalEntry;
use App\Models\Loan;
use App\Models\LoanPause;
use App\Models\LoanProduct;
use App\Models\PayrollEmployee;
use App\Models\RepaymentSchedule;
use App\Models\Scopes\BranchScope;
use App\Models\User;
use App\Models\VicobaAttendance;
use App\Models\VicobaMeeting;
use App\Models\VicobaMember;
use App\Models\VicobaShareOut;
use App\Models\VicobaTerm;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The four figures above a list: icon, name, figure, and a line that explains it.
 *
 * @phpstan-type Card array{0: string, 1: string, 2: string, 3: string}
 */
class ListCards
{
    private const RUNNING = ['Disbursed', 'Active'];

    /** @return list<Card> */
    public function waitingLoans(): array
    {
        $loans = Loan::where('status', 'Pending')->get(['id', 'client_id', 'applied_amount', 'application_date', 'created_at']);
        $asked = (float) $loans->sum('applied_amount');
        $oldest = $loans->min(fn (Loan $loan) => $loan->application_date ?? $loan->created_at);

        return [
            ['ph-hourglass-medium', 'Waiting', number_format($loans->count()), 'Not approved or refused yet'],
            ['ph-money-wavy', 'Asked for', Money::short($asked), 'By '.$this->count($loans->unique('client_id')->count(), 'client')],
            ['ph-calculator', 'Average loan', Money::short($loans->isEmpty() ? 0 : $asked / $loans->count()), 'What one application asks for'],
            ['ph-clock-countdown', 'Waits longest', $oldest ? $this->count((int) $oldest->copy()->startOfDay()->diffInDays(today()), 'day') : 'None', $oldest ? 'Since '.$oldest->format('d M Y') : 'Nothing is waiting'],
        ];
    }

    /** @return list<Card> */
    public function agreements(): array
    {
        $loans = Loan::whereIn('status', ['Approved', ...self::RUNNING])->get(['id', 'status', 'disbursed_amount', 'approved_amount']);
        $papers = Document::where('documentable_type', Loan::class)->whereIn('documentable_id', Loan::whereIn('status', ['Approved', ...self::RUNNING])->select('id'))
            ->where('type', Document::AGREEMENT)->where('verdict', '!=', Document::REFUSED)->get(['id', 'documentable_id', 'verdict']);
        $out = $loans->whereNotIn('id', $papers->pluck('documentable_id'));
        $running = $out->whereIn('status', self::RUNNING);

        return [
            ['ph-files', 'Agreements', number_format($loans->count()), 'Of approved and running loans'],
            ['ph-seal-check', 'Returned', number_format($loans->count() - $out->count()), Money::share($loans->count() - $out->count(), $loans->count(), 'came back signed')],
            ['ph-hourglass-medium', 'Not returned', number_format($out->count()), number_format($running->count()).' already paid out'],
            ['ph-warning', 'Money without a paper', Money::short($running->sum('disbursed_amount')), 'Lent on agreements not returned'],
        ];
    }

    /** @return list<Card> */
    public function activeLoans(): array
    {
        $loans = Loan::whereIn('status', self::RUNNING)->withOwed()->get();
        $lent = (float) $loans->sum('disbursed_amount');
        $late = Loan::whereIn('status', self::RUNNING)->whereHas('schedules', fn (Builder $rows) => $rows->whereIn('status', ['Pending', 'Partially_Paid'])->whereDate('due_date', '<', today()))->count();

        return [
            ['ph-check-circle', 'Running', number_format($loans->count()), 'For '.$this->count($loans->unique('client_id')->count(), 'client')],
            ['ph-hand-deposit', 'Paid out', Money::short($lent), 'On these loans'],
            ['ph-coins', 'Still owed', Money::short($loans->sum('outstanding_balance')), 'Principal and interest'],
            ['ph-warning', 'Late', number_format($late), Money::share($late, $loans->count(), 'of running loans')],
        ];
    }

    /** @return list<Card> */
    public function products(): array
    {
        $products = LoanProduct::withCount('loans')->get();
        $running = Loan::whereIn('status', self::RUNNING)->selectRaw('product_id, count(*) as loans, sum(disbursed_amount) as lent')->groupBy('product_id')->toBase()->get()->sortByDesc('lent');
        $most = $running->first();
        $monthly = $products->where('is_active', true)->where('rate_frequency', 'monthly')->pluck('interest_rate')->map(fn ($rate) => (float) $rate);

        return [
            ['ph-package', 'Products', number_format($products->count()), $products->where('is_active', true)->count().' can be chosen'],
            ['ph-files', 'Loans given', number_format($products->sum('loans_count')), number_format((int) $running->sum('loans')).' running now'],
            ['ph-trophy', 'Lent most', $most ? Money::short((float) $most->lent) : 'None', $most ? (string) $products->find($most->product_id)?->name : 'No loan is running'],
            ['ph-percent', 'Interest', $monthly->isEmpty() ? 'None' : ($monthly->min() === $monthly->max() ? $monthly->min().'%' : $monthly->min().' to '.$monthly->max().'%'), 'A month, on products in use'],
        ];
    }

    /** @return list<Card> */
    public function completedLoans(): array
    {
        $loans = Loan::where('status', 'Paid')->get(['id', 'client_id', 'disbursed_amount', 'closed_date']);
        $year = $loans->filter(fn (Loan $loan) => $loan->closed_date?->year === today()->year);
        $again = Loan::whereIn('client_id', $loans->pluck('client_id')->unique())->whereIn('status', self::RUNNING)->distinct()->count('client_id');

        return [
            ['ph-checks', 'Finished', number_format($loans->count()), 'By '.$this->count($loans->unique('client_id')->count(), 'client')],
            ['ph-money-wavy', 'Lent and paid back', Money::short($loans->sum('disbursed_amount')), 'Since the start'],
            ['ph-calendar-check', 'Finished this year', number_format($year->count()), Money::short($year->sum('disbursed_amount')).' of loans'],
            ['ph-arrows-clockwise', 'Borrowed again', number_format($again), Money::share($again, $loans->unique('client_id')->count(), 'have a loan now')],
        ];
    }

    /** @return list<Card> */
    public function disbursements(): array
    {
        $loans = Loan::whereIn('status', self::RUNNING)->whereNotNull('disbursement_date')->get(['id', 'disbursed_amount', 'disbursement_date', 'total_deductions']);
        $month = $loans->filter(fn (Loan $loan) => $loan->disbursement_date->isSameMonth(today()));
        $total = (float) $loans->sum('disbursed_amount');

        return [
            ['ph-hand-deposit', 'Paid out', Money::short($total), 'On '.$this->count($loans->count(), 'running loan')],
            ['ph-calendar-check', 'This month', Money::short($month->sum('disbursed_amount')), $this->count($month->count(), 'loan').' in '.today()->format('F')],
            ['ph-calculator', 'Average loan', Money::short($loans->isEmpty() ? 0 : $total / $loans->count()), 'What one borrower received'],
            ['ph-hourglass-medium', 'Approved, not paid out', number_format(Loan::where('status', 'Approved')->count()), Money::short(Loan::where('status', 'Approved')->sum('approved_amount')).' to hand over'],
        ];
    }

    /** @return list<Card> */
    public function pauses(): array
    {
        $pauses = LoanPause::get(['id', 'loan_id', 'created_at', 'cancelled_at', 'interest_added']);
        $kept = $pauses->whereNull('cancelled_at');

        return [
            ['ph-pause-circle', 'Pauses given', number_format($kept->count()), 'Since the start'],
            ['ph-files', 'Loans paused', number_format($kept->unique('loan_id')->count()), 'Some more than once'],
            ['ph-calendar-check', 'This year', number_format($kept->filter(fn (LoanPause $pause) => $pause->created_at->year === today()->year)->count()), 'Since January '.today()->year],
            ['ph-arrow-counter-clockwise', 'Taken back', number_format($pauses->count() - $kept->count()), Money::share($pauses->count() - $kept->count(), $pauses->count(), 'of all pauses')],
        ];
    }

    /** @return list<Card> */
    public function coveredLoans(): array
    {
        $open = Loan::whereIn('status', ['Approved', ...self::RUNNING])->get(['id', 'insurance_fee', 'applied_amount', 'disbursed_amount']);
        $covered = $open->where('insurance_fee', '>', 0);
        $size = fn (Loan $loan) => (float) ($loan->disbursed_amount ?: $loan->applied_amount);

        return [
            ['ph-umbrella', 'Insured', number_format($covered->count()), Money::share($covered->count(), $open->count(), 'of open loans')],
            ['ph-shield-check', 'Money covered', Money::short($covered->sum($size)), 'Size of the insured loans'],
            ['ph-receipt', 'Fees', Money::short($covered->sum('insurance_fee')), 'Taken at payout'],
            ['ph-shield-slash', 'Without cover', number_format($open->count() - $covered->count()), Money::share($open->count() - $covered->count(), $open->count(), 'of open loans')],
        ];
    }

    /** @return list<Card> */
    public function groups(): array
    {
        $groups = Group::withCount('members')->get();
        $members = (int) $groups->sum('members_count');
        $loans = Loan::whereIn('status', self::RUNNING)->whereNotNull('group_id');

        return [
            ['ph-users-three', 'Groups', number_format($groups->count()), $this->count($groups->where('is_active', true)->count(), 'group').' in use'],
            ['ph-users', 'Members', number_format($members), 'About '.number_format($groups->isEmpty() ? 0 : $members / $groups->count()).' in each group'],
            ['ph-money-wavy', 'Group loans', number_format((clone $loans)->count()), Money::short((clone $loans)->sum('disbursed_amount')).' lent'],
            ['ph-handshake', 'VICOBA', number_format($groups->where('is_vicoba', true)->count()), Money::share($groups->where('is_vicoba', true)->count(), $groups->count(), 'of all groups')],
        ];
    }

    /**
     * How many running loans each guarantor stands for.
     *
     * @param  list<int>  $ids
     * @return array<int, int>
     */
    public static function standing(array $ids): array
    {
        return Loan::whereIn('status', self::RUNNING)->where(fn (Builder $query) => $query->whereIn('guarantor1_id', $ids)->orWhereIn('guarantor2_id', $ids))
            ->get(['guarantor1_id', 'guarantor2_id'])->flatMap(fn (Loan $loan) => array_unique(array_filter([$loan->guarantor1_id, $loan->guarantor2_id])))->countBy()->all();
    }

    /** @return list<Card> */
    public function guarantors(): array
    {
        $all = Guarantor::get(['id', 'is_active', 'monthly_income', 'created_at']);
        $standing = Loan::whereIn('status', self::RUNNING)->get(['guarantor1_id', 'guarantor2_id'])->flatMap(fn (Loan $loan) => [$loan->guarantor1_id, $loan->guarantor2_id])->filter()->unique()->count();
        $earning = $all->where('monthly_income', '>', 0);

        return [
            ['ph-handshake', 'Guarantors', number_format($all->count()), $this->count($all->where('is_active', true)->count(), 'person', 'people').' can stand'],
            ['ph-shield-check', 'Standing now', number_format($standing), 'For loans that are running'],
            ['ph-coins', 'Average income', $earning->isEmpty() ? '—' : Money::short($earning->avg('monthly_income')), $earning->isEmpty() ? 'No income written yet' : 'Each month, where it is known'],
            ['ph-user-plus', 'New this month', number_format($all->where('created_at', '>=', today()->startOfMonth())->count()), today()->format('F Y')],
        ];
    }

    /** @return list<Card> */
    public function moves(): array
    {
        $limit = BranchScope::branchId();
        $moves = ClientMove::when($limit, fn (Builder $query) => $query->where(fn (Builder $any) => $any->where('from_branch_id', $limit)->orWhere('to_branch_id', $limit)))->get(['id', 'status', 'created_at']);
        $of = fn (string $status) => $moves->where('status', $status)->count();
        $answered = $moves->count() - $of(ClientMove::WAITING);
        $said = $moves->whereNotIn('status', [ClientMove::WAITING])->countBy('status');

        return [
            ['ph-arrows-left-right', 'Asked for', number_format($moves->count()), 'Clients to another branch'],
            ['ph-hourglass-medium', 'Waiting', number_format($of(ClientMove::WAITING)), 'For an answer'],
            ['ph-check-circle', 'Answered', number_format($answered), $said->isEmpty() ? 'None yet' : $said->map(fn (int $count, string $status) => "{$count} ".mb_strtolower($status))->implode(', ')],
            ['ph-calendar-blank', 'This month', number_format($moves->where('created_at', '>=', today()->startOfMonth())->count()), today()->format('F Y')],
        ];
    }

    /** @return list<Card> */
    public function journals(): array
    {
        $counts = JournalEntry::selectRaw('status, COUNT(*) as entries')->groupBy('status')->pluck('entries', 'status');
        $month = JournalEntry::whereDate('entry_date', '>=', today()->startOfMonth())->whereDate('entry_date', '<=', today()->endOfMonth())->where('status', 'Posted')->withSum('lines', 'debit')->get();
        $posted = (int) $counts->get('Posted', 0);

        return [
            ['ph-notebook', 'Entries', number_format($counts->sum()), 'Since the start'],
            ['ph-check-circle', 'Posted', number_format($posted), Money::share($posted, $counts->sum(), 'of all entries')],
            ['ph-hourglass-medium', 'Waiting to be posted', number_format($counts->get('Draft', 0)), number_format($counts->get('Voided', 0)).' voided'],
            ['ph-calendar-check', 'This month', Money::short($month->sum('lines_sum_debit')), 'In '.$this->count($month->count(), 'posted entry', 'posted entries')],
        ];
    }

    /** @return list<Card> */
    public function users(?int $institution): array
    {
        $users = User::where('institution_id', $institution)->get(['id', 'is_active', 'last_login_at', 'two_factor_confirmed_at', 'created_at']);
        $active = $users->where('is_active', true);
        $seen = $active->where('last_login_at', '>=', today()->subDays(7))->count();
        $safe = $active->whereNotNull('two_factor_confirmed_at')->count();

        return [
            ['ph-users', 'Users', number_format($users->count()), number_format($users->where('created_at', '>=', today()->startOfMonth())->count()).' new this month'],
            ['ph-user-check', 'Active', number_format($active->count()), Money::share($active->count(), $users->count(), 'can sign in')],
            ['ph-clock-counter-clockwise', 'Signed in, 7 days', number_format($seen), Money::share($seen, $active->count(), 'of active users')],
            ['ph-shield-check', 'Second step at sign in', number_format($safe), Money::share($safe, $active->count(), 'use a code from their phone')],
        ];
    }

    /** @return list<Card> */
    public function staff(): array
    {
        $staff = PayrollEmployee::get(['id', 'status', 'gender', 'joining_date', 'exit_date', 'contract_ends_on']);
        $now = $staff->where('status', 'Active');
        $women = $now->where('gender', 'Female')->count();
        $ending = $now->filter(fn (PayrollEmployee $one) => $one->contract_ends_on && $one->contract_ends_on >= today() && $one->contract_ends_on <= today()->addDays(60))->count();

        return [
            ['ph-users-three', 'Working now', number_format($now->count()), 'Of '.number_format($staff->count()).' ever hired'],
            ['ph-gender-female', 'Women', number_format($women), Money::share($women, $now->count(), 'of those working')],
            ['ph-user-plus', 'Joined this year', number_format($now->filter(fn (PayrollEmployee $one) => $one->joining_date?->year === today()->year)->count()), 'Since January '.today()->year],
            ['ph-calendar-x', 'Contracts that end', number_format($ending), 'In the next 60 days'],
        ];
    }

    /** @return list<Card> */
    public function dividends(): array
    {
        $all = Dividend::get(['id', 'amount', 'ends_on']);
        $lines = DividendLine::whereIn('dividend_id', $all->modelKeys())->get(['id', 'amount', 'tax', 'paid_on']);
        $waiting = $lines->whereNull('paid_on');

        return [
            ['ph-hand-coins', 'Dividends', number_format($all->count()), $all->isEmpty() ? 'None yet' : 'The last until '.$all->max('ends_on')->format('d M Y')],
            ['ph-chart-pie-slice', 'Shared out', Money::short($all->sum('amount')), 'To '.$this->count($lines->count(), 'member line')],
            ['ph-receipt', 'Tax kept back', Money::short($lines->sum('tax')), Money::share($lines->sum('tax'), $all->sum('amount'), 'of what was shared')],
            ['ph-hourglass-medium', 'Not paid yet', Money::short($waiting->sum('amount')), 'To '.$this->count($waiting->count(), 'member')],
        ];
    }

    /**
     * @param  Collection<int, ApprovalRequest>  $waiting  what the user may see
     * @return list<Card>
     */
    public function approvals(Collection $waiting, Builder $decided): array
    {
        $rows = $decided->reorder()->get(['id', 'status', 'decided_at', 'created_at']);
        $yes = $rows->where('status', 'Agreed')->count();
        $hours = $rows->whereNotNull('decided_at')->avg(fn (ApprovalRequest $one) => $one->created_at->diffInHours($one->decided_at));

        return [
            ['ph-hourglass-medium', 'Waiting', number_format($waiting->count()), $waiting->isEmpty() ? 'Nothing to answer' : 'The oldest from '.$waiting->min('created_at')->format('d M Y')],
            ['ph-coins', 'Money waiting', Money::short($waiting->sum('amount')), 'In the work not answered yet'],
            ['ph-check-circle', 'Approved', number_format($yes), Money::share($yes, $rows->count(), 'of those answered')],
            ['ph-timer', 'Time to answer', $hours === null ? '—' : ($hours < 48 ? $this->count((int) round($hours), 'hour') : $this->count((int) round($hours / 24), 'day')), 'On average'],
        ];
    }

    /** @return list<Card> */
    public function audit(): array
    {
        $total = AuditLog::count();
        $today = AuditLog::whereDate('created_at', today())->count();
        $gone = AuditLog::where('action', 'like', '%DELETE%')->count();

        return [
            ['ph-list-checks', 'Actions', number_format($total), 'Written since the start'],
            ['ph-calendar-dot', 'Today', number_format($today), today()->format('d M Y')],
            ['ph-users', 'People', number_format(AuditLog::distinct()->count('username')), 'Who changed something'],
            ['ph-trash', 'Deleted', number_format($gone), Money::share($gone, $total, 'of all actions')],
        ];
    }

    /**
     * @param  list<int>  $ids  the VICOBA groups shown
     * @return list<Card>
     */
    public function vicobaGroups(array $ids): array
    {
        $groups = Group::whereIn('id', $ids)->withSum('openVicobaLoans as owed_total', 'balance')->get();
        $members = VicobaMember::whereIn('group_id', $ids)->where('is_active', true);
        $shares = (float) VicobaMember::whereIn('group_id', $ids)->sum('share_capital');

        return [
            ['ph-users-three', 'Groups', number_format($groups->count()), number_format($groups->where('cycle_status', 'Active')->count()).' in a running cycle'],
            ['ph-users', 'Members', number_format((clone $members)->count()), 'About '.number_format($groups->isEmpty() ? 0 : (clone $members)->count() / $groups->count()).' in each group'],
            ['ph-piggy-bank', 'Shares', Money::short($shares), 'Put in by members'],
            ['ph-hand-coins', 'Owed by members', Money::short($groups->sum('owed_total')), 'On loans of the groups'],
        ];
    }

    /**
     * @param  list<int>  $ids
     * @return list<Card>
     */
    public function vicobaLeaders(array $ids): array
    {
        $terms = VicobaTerm::whereIn('group_id', $ids)->with('member.client')->get();
        $now = $terms->whereNull('ended_on');
        $women = $now->filter(fn (VicobaTerm $term) => $term->member?->client?->gender === 'Female')->count();
        $full = $now->groupBy('group_id')->count();

        return [
            ['ph-crown-simple', 'Leaders now', number_format($now->count()), 'In '.$this->count($full, 'group')],
            ['ph-gender-female', 'Women', number_format($women), Money::share($women, $now->count(), 'of the leaders')],
            ['ph-warning', 'Groups without leaders', number_format(count($ids) - $full), 'Nobody holds a post'],
            ['ph-clock-counter-clockwise', 'Terms ended', number_format($terms->count() - $now->count()), 'They led before'],
        ];
    }

    /**
     * @param  list<int>  $ids
     * @return list<Card>
     */
    public function vicobaMeetings(array $ids): array
    {
        $meetings = VicobaMeeting::whereIn('group_id', $ids)->get(['id', 'meeting_date', 'cash_in', 'cash_out']);
        $month = $meetings->filter(fn (VicobaMeeting $meeting) => $meeting->meeting_date->isSameMonth(today()));
        $marks = VicobaAttendance::whereIn('meeting_id', $meetings->modelKeys())->selectRaw('status, COUNT(*) as number')->groupBy('status')->pluck('number', 'status');

        return [
            ['ph-calendar-check', 'Held', number_format($meetings->count()), $month->count().' in '.today()->format('F')],
            ['ph-user-check', 'Came', $marks->sum() > 0 ? number_format(($marks->get('Present', 0) + $marks->get('Late', 0)) / $marks->sum() * 100).'%' : '—', 'Of members, at all meetings'],
            ['ph-arrow-down', 'Came in', Money::short($meetings->sum('cash_in')), Money::short($month->sum('cash_in')).' this month'],
            ['ph-arrow-up', 'Lent out', Money::short($meetings->sum('cash_out')), Money::short($month->sum('cash_out')).' this month'],
        ];
    }

    /**
     * @param  list<int>  $ids
     * @return list<Card>
     */
    public function vicobaShareOuts(array $ids): array
    {
        $past = VicobaShareOut::whereIn('group_id', $ids)->get(['id', 'paid', 'profit', 'shared_on']);
        $groups = Group::whereIn('id', $ids)->get(['id', 'cycle_status', 'loan_fund']);
        $running = $groups->where('cycle_status', 'Active');

        return [
            ['ph-arrows-clockwise', 'Cycles running', number_format($running->count()), Money::share($running->count(), $groups->count(), 'of the groups')],
            ['ph-vault', 'In the loan funds', Money::short($running->sum('loan_fund')), 'Cash not lent now'],
            ['ph-hand-heart', 'Shared out before', Money::short($past->sum('paid')), 'In '.$this->count($past->count(), 'share-out')],
            ['ph-trend-up', 'Profit of members', Money::short($past->sum('profit')), 'In past cycles'],
        ];
    }

    /**
     * @param  Collection<int, mixed>  $accounts
     * @return list<Card>
     */
    public function dormant(Collection $accounts, int $days): array
    {
        $money = (float) $accounts->sum('balance');

        return [
            ['ph-moon', 'Quiet accounts', number_format($accounts->count()), "Nothing done for {$days} days"],
            ['ph-coins', 'Money in them', Money::short($money), 'It belongs to the savers'],
            ['ph-users', 'Clients', number_format($accounts->unique('client_id')->count()), 'Call them'],
            ['ph-trend-up', 'Biggest one', Money::short($accounts->max('balance')), Money::share($accounts->max('balance'), $money, 'of that money')],
        ];
    }

    /**
     * @param  Collection<int, mixed>  $logs
     * @return list<Card>
     */
    public function suspicious(Collection $logs): array
    {
        $of = fn (string $status) => $logs->where('status', $status)->count();

        return [
            ['ph-warning', 'Written down', number_format($logs->count()), Money::short($logs->sum('amount')).' in all'],
            ['ph-note-pencil', 'Not looked at', number_format($of('Logged')), Money::share($of('Logged'), $logs->count(), 'of all')],
            ['ph-magnifying-glass', 'Being looked at', number_format($of('Under_Review')), Money::share($of('Under_Review'), $logs->count(), 'of all')],
            ['ph-paper-plane-tilt', 'Filed', number_format($of('Filed')), Money::share($of('Filed'), $logs->count(), 'of all')],
        ];
    }

    /**
     * @param  Collection<int, object>  $late  rows of CreditScoringService::watchlist
     * @return list<Card>
     */
    public function watchlist(Collection $late): array
    {
        $serious = $late->where('dpd', '>', 30)->count();
        $owed = (float) $late->sum(fn (object $row) => $row->loan->schedules->sum(fn (RepaymentSchedule $schedule) => $schedule->unpaid()));

        return [
            ['ph-warning', 'Late loans', number_format($late->count()), 'Of '.$this->count($late->unique(fn (object $row) => $row->loan->client_id)->count(), 'client')],
            ['ph-hourglass-medium', 'Should be paid by now', Money::short($late->sum('overdue')), Money::share($late->sum('overdue'), $owed, 'of what they owe')],
            ['ph-calendar-x', 'More than 30 days', number_format($serious), Money::share($serious, $late->count(), 'of late loans')],
            ['ph-clock-countdown', 'Latest of all', $this->count((int) $late->max('dpd'), 'day'), 'After the day to pay'],
        ];
    }

    /** @return list<Card> */
    public function tasks(Builder $tasks): array
    {
        $open = (clone $tasks)->whereNull('done_at')->get(['id', 'due_on']);
        $late = $open->filter(fn ($task) => $task->due_on < today())->count();
        $done = (clone $tasks)->where('done_at', '>=', today()->startOfMonth())->count();

        return [
            ['ph-list-checks', 'To do', number_format($open->count()), 'Not done yet'],
            ['ph-calendar-dot', 'Today', number_format($open->filter(fn ($task) => $task->due_on->isToday())->count()), today()->format('d M Y')],
            ['ph-warning', 'Past their day', number_format($late), Money::share($late, $open->count(), 'of what is to do')],
            ['ph-check-circle', 'Done this month', number_format($done), today()->format('F Y')],
        ];
    }

    /** @return list<Card> */
    public function institutions(): array
    {
        $all = Institution::with('currentSubscription')->get(['id', 'is_active', 'created_at']);
        $with = fn (string $status) => $all->filter(fn (Institution $one): bool => $one->currentSubscription?->status === $status);
        $ended = $all->filter(fn (Institution $one): bool => (bool) $one->currentSubscription?->isLapsed());

        return [
            ['ph-bank', 'Institutions', number_format($all->count()), number_format($all->where('created_at', '>=', today()->startOfMonth())->count()).' new this month'],
            ['ph-seal-check', 'On a paid plan', number_format($with('Active')->count()), Money::share($with('Active')->count(), $all->count(), 'of institutions')],
            ['ph-hourglass-medium', 'On trial', number_format($with('Trial')->count()), number_format($ended->count()).' ended and did not pay'],
            ['ph-prohibit', 'Switched off', number_format($all->where('is_active', false)->count()), 'Cannot sign in'],
        ];
    }

    /** @return list<Card> */
    public function planInvoices(): array
    {
        $all = BillingInvoice::get(['amount', 'status', 'due_date', 'paid_at']);
        $open = $all->whereIn('status', ['Pending', 'Overdue']);
        $late = $open->filter(fn (BillingInvoice $one): bool => (bool) $one->due_date?->lt(today()));
        $paid = $all->where('status', 'Paid');
        $month = $paid->filter(fn (BillingInvoice $one): bool => (bool) $one->paid_at?->gte(today()->startOfMonth()));

        return [
            ['ph-money-wavy', 'Paid this month', Money::short($month->sum('amount')), number_format($month->count()).' '.Str::plural('invoice', $month->count())],
            ['ph-hourglass-medium', 'Waiting', Money::short($open->sum('amount')), number_format($open->count()).' '.Str::plural('invoice', $open->count())],
            ['ph-warning-circle', 'Late', Money::short($late->sum('amount')), number_format($late->count()).' past the due day'],
            ['ph-receipt', 'Paid since the start', Money::short($paid->sum('amount')), 'Of '.number_format($all->count()).' invoices'],
        ];
    }

    /**
     * @param  Collection<int, Intermediary>  $all  with in_force_count
     * @return list<Card>
     */
    public function intermediaries(Collection $all): array
    {
        $active = $all->where('is_active', true);
        $expired = $active->filter(fn (Intermediary $one) => $one->licenceExpired())->count();
        $soon = $active->filter(fn (Intermediary $one) => $one->licence_expires_on && ! $one->licenceExpired() && $one->licence_expires_on->lte(today()->addDays(60)))->count();

        return [
            ['ph-handshake', 'Selling for you', number_format($active->count()), Money::share($active->count(), $all->count(), 'of all written here')],
            ['ph-file-text', 'Policies in force', number_format($all->sum('in_force_count')), 'Sold by them'],
            ['ph-calendar-x', 'Licence ends soon', number_format($soon), 'In the next 60 days'],
            ['ph-warning', 'Licence ended', number_format($expired), $expired ? 'They may not sell' : 'All may sell'],
        ];
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows  one for each product
     * @return list<Card>
     */
    public function loanProducts(Collection $rows): array
    {
        $lent = (float) $rows->sum('disbursed');
        $owed = (float) $rows->sum('outstanding');

        return [
            ['ph-package', 'Products lent', number_format($rows->count()), $this->count((int) $rows->sum('total_loans'), 'loan').' in all'],
            ['ph-hand-deposit', 'Paid out', Money::short($lent), $rows->isEmpty() ? 'Nothing yet' : 'Most in '.$rows->sortByDesc('disbursed')->first()['product']],
            ['ph-coins', 'Still owed', Money::short($owed), Money::share($owed, $lent, 'of what was paid out')],
            ['ph-warning', 'At risk', Money::short($rows->sum('par_amount')), Money::share($rows->sum('par_amount'), $owed, 'of what is owed')],
        ];
    }

    private function count(int $number, string $one, ?string $many = null): string
    {
        return number_format($number).' '.($number === 1 ? $one : ($many ?? $one.'s'));
    }
}
