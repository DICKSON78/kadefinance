<?php

namespace App\Services\Insurance;

use App\Models\Insurance\Intermediary;
use App\Models\Insurance\Policy;
use App\Models\Insurance\Settlement;
use App\Models\Insurance\Transaction;
use App\Support\Tenant;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** What the company owes agents, reinsurers and the tax authority, and the money that settles it. */
class Settlements
{
    public const REINSURER_TYPES = ['Paid to reinsurer', 'Received from reinsurer', 'Set off'];

    public const TAX_TYPES = ['VAT paid', 'Levy paid'];

    public function __construct(private Reinsurance $reinsurance, private Books $books) {}

    /**
     * Commission of every intermediary. It becomes payable in step with the premium the customer pays.
     *
     * @return Collection<int, array{intermediary: Intermediary, policies: int, premium: float, earned: float, paid: float, payable: float, waiting: float}>
     */
    public function commissions(int $institutionId): Collection
    {
        $totals = Policy::where('institution_id', $institutionId)->whereNotNull('intermediary_id')->whereNotNull('policy_no')
            ->withSum('transactions', 'premium')->withSum('transactions', 'commission')->withSum('transactions', 'total')
            ->withSum(['receipts as received' => fn ($query) => $query->whereNull('reversed_at')->where('kind', 'Receipt')], 'amount')
            ->withSum(['receipts as refunded' => fn ($query) => $query->whereNull('reversed_at')->where('kind', 'Refund')], 'amount')
            ->get()->groupBy('intermediary_id');
        $paid = Settlement::where('institution_id', $institutionId)->where('type', 'Commission paid')->toBase()
            ->selectRaw('intermediary_id, SUM(amount) as amount')->groupBy('intermediary_id')->pluck('amount', 'intermediary_id');

        return Intermediary::where('institution_id', $institutionId)->orderBy('name')->get()->map(function (Intermediary $one) use ($totals, $paid) {
            $policies = $totals->get($one->id, collect());
            $earned = (float) $policies->sum('transactions_sum_commission');
            $released = (float) $policies->sum(function (Policy $policy) {
                $billed = (float) $policy->transactions_sum_total;
                $part = $billed > 0 ? min(1, max(0, ((float) $policy->received - (float) $policy->refunded) / $billed)) : 1;

                return round((float) $policy->transactions_sum_commission * $part, 2);
            });
            $given = (float) ($paid[$one->id] ?? 0);

            return [
                'intermediary' => $one, 'policies' => $policies->count(), 'premium' => (float) $policies->sum('transactions_sum_premium'), 'earned' => round($earned, 2),
                'paid' => $given, 'payable' => round($released - $given, 2), 'waiting' => round($earned - $released, 2),
            ];
        });
    }

    /** @return array{'VAT paid': float, 'Levy paid': float} What is owed on each premium tax. */
    public function taxes(int $institutionId): array
    {
        $charged = Transaction::where('institution_id', $institutionId)->toBase()->selectRaw('SUM(vat) as vat, SUM(levy + stamp_duty) as levy')->first();
        $paid = Settlement::where('institution_id', $institutionId)->whereIn('type', self::TAX_TYPES)->toBase()->selectRaw('type, SUM(amount) as amount')->groupBy('type')->pluck('amount', 'type');

        return [
            'VAT paid' => round((float) $charged->vat - (float) ($paid['VAT paid'] ?? 0), 2),
            'Levy paid' => round((float) $charged->levy - (float) ($paid['Levy paid'] ?? 0), 2),
        ];
    }

    /** @param  array{type: string, amount: float|string, settled_on: string, method?: string|null, reference?: string|null, intermediary_id?: int|null, reinsurer_id?: int|null}  $data */
    public function record(array $data): Settlement
    {
        return DB::transaction(function () use ($data) {
            $institutionId = Tenant::currentId();
            DB::table('institutions')->where('id', $institutionId)->lockForUpdate()->first();
            $amount = (float) $data['amount'];
            $withholding = 0.0;

            if ($data['type'] === 'Commission paid') {
                $account = $this->commissions($institutionId)->firstWhere('intermediary.id', $data['intermediary_id']);
                $limit = $account['payable'];
                $withholding = round($amount * (float) $account['intermediary']->withholding_rate / 100, 2);
            } elseif (in_array($data['type'], self::TAX_TYPES, true)) {
                $limit = $this->taxes($institutionId)[$data['type']];
            } else {
                $account = $this->reinsurance->accounts($institutionId)->firstWhere('reinsurer.id', $data['reinsurer_id']);
                $limit = match ($data['type']) {
                    'Paid to reinsurer' => $account['payable'],
                    'Received from reinsurer' => $account['receivable'],
                    'Set off' => min($account['payable'], $account['receivable']),
                };
            }
            if ($amount > $limit) {
                throw ValidationException::withMessages(['amount' => 'Only TZS '.number_format(max(0, $limit), 2).' is owed.']);
            }

            $settlement = Settlement::create([
                ...$data, 'method' => $data['type'] === 'Set off' ? null : $data['method'], 'institution_id' => $institutionId, 'withholding' => $withholding,
                'settlement_no' => Numbers::next('ins_settlements', 'settlement_no', 'SET', $institutionId), 'created_by' => Auth::id(),
            ]);
            $this->books->settlement($settlement->load('intermediary', 'reinsurer'));

            return $settlement;
        });
    }
}
