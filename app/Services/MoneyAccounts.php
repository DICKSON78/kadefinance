<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\BankAccount;
use App\Models\Coa;
use App\Models\InstitutionSetting;
use App\Models\JournalEntryLine;
use App\Models\LoanProduct;
use App\Models\MoneyMove;
use App\Models\SavingsProduct;
use App\Models\Scopes\BranchScope;
use App\Models\User;
use App\Support\ChartOfAccounts;
use App\Support\MoneyPlaces;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as BaseCollection;
use Illuminate\Support\Facades\DB;

/**
 * Where the institution keeps its money. Each bank account, phone line and cash box has its own account
 * in the books, so what it holds, what left it and what came in is always the sum of posted journals.
 */
class MoneyAccounts
{
    /** Whether money can leave only an account that has it. On unless the institution switched it off. */
    public const SETTING = 'money_must_be_there';

    /** How something is paid => the first account of that kind in the books. */
    public const CODES = ['Cash' => JournalPoster::CASH, 'Bank' => JournalPoster::BANK, 'Mobile_Money' => JournalPoster::MOBILE_MONEY];

    private const OTHER_CODES = ['1200', '1300'];

    /** Corrections put right what was written before, and the money of VICOBA groups is watched in their own books. */
    private const NOT_CHECKED = ['bank_line', 'loan_repayment_adjustment', 'till_difference', 'client_move', 'branch_transfer_back', 'opening_loan', 'opening_savings', 'account_revalued'];

    /** @return Collection<int, BankAccount> Those in use first, the main one of each kind before the others. */
    public function all(int $institutionId): Collection
    {
        $this->ensureFirst($institutionId);

        return BankAccount::where('institution_id', $institutionId)->with(['coa', 'branch', 'keeper'])->get()
            ->sortBy(fn (BankAccount $account) => [$account->isOpen() ? 0 : 1, array_search($account->kind, array_keys(self::CODES), true), $account->is_main ? 0 : 1, $account->name])->values();
    }

    /**
     * What the forms may choose from. Nothing until some kind has more than one account, for then there is nothing to choose.
     *
     * @return BaseCollection<int, array{id: int, kind: string, name: string, main: bool, held: ?float}>
     */
    public function choices(int $institutionId, User $user): BaseCollection
    {
        if (! collect(['accounting.manage', 'loans.disburse', 'loans.repay', 'savings.transact', 'ins.cash'])->contains(fn (string $ability) => $user->can($ability))) {
            return collect();
        }
        $open = BankAccount::where('institution_id', $institutionId)->where('status', 'Active')->whereNotNull('coa_id')->when(BranchScope::branchId(), fn ($query, int $branch) => $query->where(fn ($query) => $query->whereNull('branch_id')->orWhere('branch_id', $branch)))->orderByDesc('is_main')->orderBy('name')->get();
        if ($open->countBy('kind')->max() < 2) {
            return collect();
        }
        $held = $user->can('accounting.manage') ? $this->balances($open->pluck('coa_id')->all(), today()->toDateString()) : null;
        $main = $open->where('is_main', true)->sortByDesc(fn (BankAccount $account) => $account->branch_id && $account->branch_id === $user->branch_id)->unique('kind')->modelKeys();

        return $open->map(fn (BankAccount $account) => ['id' => $account->id, 'kind' => $account->kind, 'name' => $account->name.($account->isForeign() ? ' ('.$account->currency.')' : ''), 'main' => in_array($account->id, $main, true), 'held' => $held === null ? null : (float) ($held[$account->coa_id] ?? 0)])->toBase()->values();
    }

    /** The accounts every chart starts with are the first three places. */
    private function ensureFirst(int $institutionId): void
    {
        if (BankAccount::withoutGlobalScopes()->where('institution_id', $institutionId)->count() >= 3) {
            return;
        }
        ChartOfAccounts::ensureFor($institutionId);
        foreach (self::CODES as $kind => $code) {
            $coa = Coa::withoutGlobalScopes()->where('institution_id', $institutionId)->where('code', $code)->first();
            if ($coa) {
                BankAccount::withoutGlobalScopes()->firstOrCreate(['coa_id' => $coa->id], ['name' => $coa->name, 'kind' => $kind, 'status' => 'Active', 'institution_id' => $institutionId, 'is_main' => true]);
            }
        }
    }

    /** @param  array{name: string, kind: string, provider?: ?string, account_number?: ?string, branch_id?: ?int}  $data */
    public function open(int $institutionId, array $data, User $by): BankAccount
    {
        return DB::transaction(function () use ($institutionId, $data, $by): BankAccount {
            $this->ensureFirst($institutionId);
            $first = Coa::withoutGlobalScopes()->where('institution_id', $institutionId)->where('code', self::CODES[$data['kind']])->lockForUpdate()->firstOrFail();
            $used = Coa::withoutGlobalScopes()->where('institution_id', $institutionId)->pluck('code')->flip();
            $code = collect(range((int) $first->code + 1, (int) $first->code + 99))->first(fn (int $code) => ! $used->has((string) $code));
            if (! $code) {
                throw new \DomainException('There is no room for another account of this kind.');
            }
            $coa = Coa::create(['code' => (string) $code, 'name' => $data['name'], 'type' => 'Asset', 'normal_balance' => 'Debit', 'parent_id' => $first->id, 'is_active' => true, 'institution_id' => $institutionId]);
            $account = BankAccount::create([...$data, 'bank_name' => $data['kind'] === 'Bank' ? MoneyPlaces::name('Bank', $data['provider'] ?? null) : null, 'status' => 'Active', 'institution_id' => $institutionId, 'coa_id' => $coa->id, 'created_by' => $by->id]);
            app(Currencies::class)->forget();
            AuditLog::record('CREATE', $account, $coa->code, 'New money account: '.$account->name);

            return $account;
        });
    }

    /** From now on, money of this kind goes here unless somebody chooses another account. */
    public function makeMain(BankAccount $account): void
    {
        if (! $account->isOpen()) {
            throw new \DomainException('Open the account first.');
        }
        if ($account->isForeign()) {
            throw new \DomainException('An account in '.$account->currency.' is chosen each time. The main account holds shillings.');
        }
        if ($account->kind === 'Cash') {
            throw new \DomainException('Cash in hand stays the main cash account, for the tills of the cashiers count it.');
        }
        DB::transaction(function () use ($account): void {
            BankAccount::withoutGlobalScopes()->where('institution_id', $account->institution_id)->where('kind', $account->kind)->where('branch_id', $account->branch_id)->lockForUpdate()->update(['is_main' => false]);
            $account->update(['is_main' => true]);
            AuditLog::record('UPDATE', $account, $account->coa->code, $account->name.' is now the main '.strtolower(MoneyPlaces::METHODS[$account->kind]).' account');
        });
    }

    public function close(BankAccount $account): void
    {
        DB::transaction(function () use ($account): void {
            $account = BankAccount::whereKey($account->id)->lockForUpdate()->firstOrFail();
            if ($account->is_main && ! $account->branch_id) {
                throw new \DomainException('Choose another main account of this kind first.');
            }
            if ($account->isForeign() && ! ($this->foreign([$account->coa_id])[$account->coa_id] ?? 0.0)) {
                // Its own money is gone; shillings left in the books are an exchange difference.
                app(Currencies::class)->revalue($account, 1.0, today(), auth()->id());
            }
            if ($held = $this->balance($account->coa_id)) {
                throw new \DomainException('It still holds TZS '.number_format($held, 2).'. Move the money first.');
            }
            $account->update(['status' => 'Closed', 'is_main' => false]);
            AuditLog::record('UPDATE', $account, $account->coa->code, 'Closed money account: '.$account->name);
        });
    }

    public function reopen(BankAccount $account): void
    {
        $account->update(['status' => 'Active']);
        AuditLog::record('UPDATE', $account, $account->coa->code, 'Opened money account again: '.$account->name);
    }

    /** @return list<int> Every account in the books that holds money; of every institution when none is given. */
    public function coaIds(?int $institutionId): array
    {
        $of = fn (string $model) => $model::withoutGlobalScopes()->when($institutionId, fn ($query) => $query->where('institution_id', $institutionId));
        $own = $of(LoanProduct::class)->whereNotNull('coa_cash_account')->pluck('coa_cash_account')
            ->merge($of(SavingsProduct::class)->whereNotNull('coa_cash_account')->pluck('coa_cash_account'))
            ->merge($of(BankAccount::class)->whereNotNull('coa_id')->pluck('coa_id'));

        return $of(Coa::class)->where(fn ($query) => $query->whereIn('code', [...array_values(self::CODES), ...self::OTHER_CODES])->orWhereIn('id', $own))->pluck('id')->all();
    }

    /**
     * The account in the books that money of a kind moves through: the one chosen on the form, else the main one of the branch, else the main one.
     *
     * @return int|null Null when the code is not one of money, or the institution has only the first accounts.
     */
    public function accountFor(int $institutionId, string $code, ?int $branchId): ?int
    {
        $kind = array_search($code, self::CODES, true);
        if ($kind === false) {
            return null;
        }
        $accounts = BankAccount::withoutGlobalScopes()->where('institution_id', $institutionId)->where('kind', $kind);
        if ($chosen = $this->chosen()) {
            $account = (clone $accounts)->whereKey($chosen)->first();
            if ($account && ! $account->isOpen()) {
                throw new \DomainException($account->name.' is closed. Choose another account.');
            }
            if ($account) {
                return $account->coa_id;
            }
        }

        return $accounts->where('is_main', true)->where('status', 'Active')
            ->where(fn ($query) => $query->whereNull('branch_id')->when($branchId, fn ($query) => $query->orWhere('branch_id', $branchId)))
            ->orderByRaw('branch_id is null')->value('coa_id');
    }

    /** Somebody picked this account on the form; it then goes before the account a product has of its own. */
    public function isChosen(int $institutionId, string $code): bool
    {
        $chosen = $this->chosen();

        return $chosen && BankAccount::withoutGlobalScopes()->whereKey($chosen)->where('institution_id', $institutionId)->where('kind', array_search($code, self::CODES, true))->exists();
    }

    private function chosen(): int
    {
        $chosen = request()->input('money_account_id');

        return is_scalar($chosen) ? (int) $chosen : 0;
    }

    /** What an account in the books holds, from all its posted journals. */
    public function balance(int $coaId): float
    {
        return $this->balances([$coaId])[$coaId] ?? 0.0;
    }

    /**
     * @param  list<int>  $coaIds
     * @return array<int, float>
     */
    public function balances(array $coaIds, ?string $upTo = null): array
    {
        return JournalEntryLine::withoutGlobalScopes()->toBase()->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_lines.journal_id')
            ->whereIn('journal_entry_lines.coa_id', $coaIds)->where('journal_entries.status', 'Posted')
            ->when($upTo, fn ($query) => $query->whereDate('journal_entries.entry_date', '<=', $upTo))
            ->groupBy('journal_entry_lines.coa_id')->selectRaw('journal_entry_lines.coa_id, SUM(journal_entry_lines.debit - journal_entry_lines.credit) as amount')
            ->pluck('amount', 'coa_id')->map(fn ($amount) => round((float) $amount, 2))->all();
    }

    /**
     * What accounts of another currency hold in that currency.
     *
     * @param  list<int>  $coaIds
     * @return array<int, float>
     */
    public function foreign(array $coaIds, ?string $upTo = null): array
    {
        return JournalEntryLine::withoutGlobalScopes()->toBase()->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_lines.journal_id')
            ->whereIn('journal_entry_lines.coa_id', $coaIds)->whereNotNull('journal_entry_lines.fx_amount')->where('journal_entries.status', 'Posted')
            ->when($upTo, fn ($query) => $query->whereDate('journal_entries.entry_date', '<=', $upTo))
            ->groupBy('journal_entry_lines.coa_id')->selectRaw('journal_entry_lines.coa_id, SUM(journal_entry_lines.fx_amount) as amount')
            ->pluck('amount', 'coa_id')->map(fn ($amount) => round((float) $amount, 2))->all();
    }

    public static function mustBeThere(int $institutionId): bool
    {
        return InstitutionSetting::getValue($institutionId, self::SETTING, '1') === '1';
    }

    /**
     * Money cannot leave a place that does not have it. Each account is locked while it is counted,
     * so two payments at the same moment cannot both take the last shilling.
     *
     * @param  array<int, float>  $change  Account => debit less credit.
     * @param  string|null  $day  The day it carries, when that is not today: the money had to be there then, and must be there still.
     */
    public function ensureCovers(int $institutionId, ?string $type, array $change, ?string $day = null): void
    {
        $out = array_filter($change, fn (float $amount) => $amount < 0);
        if ($out === [] || str_ends_with((string) $type, '_reversal') || str_starts_with((string) $type, 'vicoba_') || in_array($type, self::NOT_CHECKED, true)) {
            return;
        }
        $out = array_intersect_key($out, array_flip($this->coaIds($institutionId)));
        if ($out === [] || ! self::mustBeThere($institutionId)) {
            return;
        }
        $accounts = Coa::withoutGlobalScopes()->whereKey(array_keys($out))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $held = $this->balances(array_keys($out));
        $then = $day !== null && $day < today()->toDateString() ? $this->balances(array_keys($out), $day) : null;
        foreach ($out as $coaId => $amount) {
            $has = $held[$coaId] ?? 0.0;
            if ($then !== null && round($has + $amount, 2) >= 0 && round(($then[$coaId] ?? 0.0) + $amount, 2) < 0) {
                throw new \DomainException($accounts[$coaId]->name.' held TZS '.number_format($then[$coaId] ?? 0, 2).' on '.date('d M Y', strtotime($day)).', which is less than the TZS '.number_format(-$amount, 2).' to be paid on that day. Correct the date, or write when the money came in first.');
            }
            if (round($has + $amount, 2) < 0) {
                throw new \DomainException($accounts[$coaId]->name.' holds TZS '.number_format($has, 2).', which is less than the TZS '.number_format(-$amount, 2).' to be paid. Put money in at Accounting, Money, or pay from another account.');
            }
        }
    }

    /** @param  array{kind: string, from_coa_id?: ?int, to_coa_id?: ?int, source?: ?string, amount: float|string, fee?: float|string|null, moved_on: string, reference?: ?string, note?: ?string, branch_id?: ?int}  $data */
    public function move(int $institutionId, array $data, User $by): MoneyMove
    {
        return DB::transaction(function () use ($institutionId, $data, $by): MoneyMove {
            $move = MoneyMove::create([...$data, 'fee' => $data['fee'] ?? 0, 'institution_id' => $institutionId, 'created_by' => $by->id,
                'move_no' => 'MM-'.str_pad((string) ((MoneyMove::withoutGlobalScopes()->max('id') ?? 0) + 1), 5, '0', STR_PAD_LEFT)]);
            app(JournalPoster::class)->post(app(JournalPoster::class)->moneyMove($move));
            // Bought or sold at another price than our rate: the difference shows at once.
            foreach ($move->fx_amount ? BankAccount::withoutGlobalScopes()->whereIn('coa_id', array_filter([$move->from_coa_id, $move->to_coa_id]))->where('currency', '!=', Currencies::HOME)->get() : [] as $account) {
                app(Currencies::class)->revalue($account, Currencies::rate($institutionId, $account->currency), today(), $by->id);
            }
            AuditLog::record('CREATE', $move, $move->move_no, $move->describe().', TZS '.number_format($move->amount));

            return $move;
        });
    }

    public function reverse(MoneyMove $move, string $reason, User $by): void
    {
        DB::transaction(function () use ($move, $reason, $by): void {
            $move = MoneyMove::whereKey($move->id)->lockForUpdate()->firstOrFail();
            if ($move->reversed_at) {
                throw new \DomainException('This was already reversed.');
            }
            app(JournalPoster::class)->undo('money_move', $move->id, $reason, $by->id);
            $move->update(['reversed_at' => now(), 'reversal_reason' => $reason]);
            AuditLog::record('REVERSE', $move, $move->move_no, 'Reversed: '.$reason);
        });
    }
}
