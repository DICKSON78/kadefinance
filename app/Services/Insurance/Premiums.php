<?php

namespace App\Services\Insurance;

use App\Models\Insurance\Policy;
use App\Models\Insurance\Receipt;
use App\Models\Insurance\Transaction;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Premium received from the insured and premium given back. */
class Premiums
{
    public function __construct(private Books $books) {}

    /** @param  array{received_on: string, amount: float|string, method: string, reference?: string|null}  $data */
    public function record(Policy $policy, string $kind, array $data): Receipt
    {
        return DB::transaction(function () use ($policy, $kind, $data) {
            $policy = Policy::lockForUpdate()->with('transactions', 'receipts')->findOrFail($policy->id);
            $limit = $kind === 'Refund' ? -$policy->balance() : $policy->balance();
            if ((float) $data['amount'] > $limit) {
                throw ValidationException::withMessages(['amount' => $kind === 'Refund'
                    ? 'The company owes this customer TZS '.number_format(max(0, $limit), 2).' only.'
                    : 'The customer owes TZS '.number_format(max(0, $limit), 2).' only.']);
            }

            $receipt = $policy->receipts()->create([
                'institution_id' => $policy->institution_id, 'branch_id' => $policy->branch_id, 'kind' => $kind, 'created_by' => Auth::id(),
                'receipt_no' => Numbers::next('ins_receipts', 'receipt_no', $kind === 'Refund' ? 'REF' : 'RCP', $policy->institution_id), ...$data,
            ]);
            $this->books->receipt($receipt);

            return $receipt;
        });
    }

    public function reverse(Receipt $receipt, string $reason): void
    {
        DB::transaction(function () use ($receipt, $reason) {
            $receipt = Receipt::lockForUpdate()->with('policy')->findOrFail($receipt->id);
            if ($receipt->reversed_at) {
                throw ValidationException::withMessages(['receipt' => 'This receipt is already reversed.']);
            }
            $receipt->update(['reversed_at' => now(), 'reversed_by' => Auth::id(), 'reverse_reason' => $reason]);
            $this->books->receiptReversal($receipt);
        });
    }

    /**
     * Policies with premium still to be paid, and how long the part that is late has waited.
     *
     * @return Collection<int, array{policy: Policy, owed: float, overdue: float, buckets: array<string, float>}>
     */
    public function debtors(): Collection
    {
        $sums = fn ($query, string $sql) => $query->whereColumn('policy_id', 'ins_policies.id')->selectRaw("COALESCE({$sql}, 0)");
        $paid = "SUM(CASE WHEN kind = 'Refund' THEN -amount ELSE amount END)";

        return Policy::whereNotNull('policy_no')
            ->select('ins_policies.*')
            ->selectSub($sums(Transaction::query(), 'SUM(total)'), 'billed')
            ->selectSub($sums(Receipt::whereNull('reversed_at'), $paid), 'paid')
            ->with('customer:id,name,phone', 'product:id,name', 'instalmentPlan')->get()->toBase()
            ->map(function (Policy $policy) {
                $left = (float) $policy->getAttribute('paid');
                $buckets = ['Not due' => 0.0, '1 to 30 days' => 0.0, '31 to 60 days' => 0.0, '61 to 90 days' => 0.0, 'Over 90 days' => 0.0];
                // Money received settles the oldest instalment first.
                foreach ($policy->instalmentPlan as $row) {
                    $open = round(max(0, (float) $row->amount - max(0, $left)), 2);
                    $left -= (float) $row->amount;
                    $late = (int) $row->due_on->diffInDays(today());
                    $buckets[match (true) {
                        $late <= 0 => 'Not due', $late <= 30 => '1 to 30 days', $late <= 60 => '31 to 60 days', $late <= 90 => '61 to 90 days', default => 'Over 90 days'
                    }] += $open;
                }
                $owed = round((float) $policy->getAttribute('billed') - (float) $policy->getAttribute('paid'), 2);

                return ['policy' => $policy, 'owed' => $owed, 'overdue' => round(array_sum($buckets) - $buckets['Not due'], 2), 'buckets' => $buckets];
            })->where('owed', '!=', 0.0)->values();
    }
}
