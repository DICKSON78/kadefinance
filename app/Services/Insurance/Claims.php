<?php

namespace App\Services\Insurance;

use App\Models\InstitutionSetting;
use App\Models\Insurance\Claim;
use App\Models\Insurance\ClaimMovement;
use App\Models\Insurance\ClaimRule;
use App\Models\Insurance\Policy;
use App\Models\Insurance\PolicyItem;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Follows a claim from the report of a loss to its payment, and keeps the money set aside right. */
class Claims
{
    /** Steps an officer dates, each only after the one before it. */
    public const DATED_STEPS = ['acknowledged_on', 'documents_on', 'assessor_on', 'report_on', 'voucher_on', 'signed_on'];

    public function __construct(private Reinsurance $reinsurance, private Books $books, private ClaimScreening $screening) {}

    /** @param  array<string, mixed>  $data */
    public function register(Policy $policy, array $data): Claim
    {
        return DB::transaction(function () use ($policy, $data) {
            $policy = Policy::lockForUpdate()->with('items', 'product')->findOrFail($policy->id);
            $this->must($policy->coversDate($data['loss_on']), "The policy did not cover {$data['loss_on']}.", 'loss_on');
            $item = $policy->items->firstWhere('id', $data['item_id'] ?? null);
            $this->must($item === null || $item->coveredOn($data['loss_on']), 'This item was not covered on that day.', 'item_id');
            $this->must((float) $data['estimate'] <= $this->limit($policy, $item?->id, $data['loss_on']), 'The estimate is above the sum insured.', 'estimate');

            $claim = $policy->claims()->create([
                'institution_id' => $policy->institution_id, 'branch_id' => $policy->branch_id, 'claim_no' => Numbers::next('ins_claims', 'claim_no', 'CLM', $policy->institution_id),
                'status' => 'Registered', 'created_by' => Auth::id(), ...$data,
            ]);
            $this->reinsurance->attach($claim);
            $this->move($claim, 'Reserve', (float) $data['estimate'], ['note' => 'First estimate']);
            $this->screening->run($claim);

            return $claim;
        });
    }

    /** @param  array<string, mixed>  $extra  Assessor name and phone, or the assessed amount and note of the report. */
    public function step(Claim $claim, string $step, string $date, array $extra = []): void
    {
        DB::transaction(function () use ($claim, $step, $date, $extra) {
            $claim = $this->lock($claim);
            $this->must($claim->isOpen(), 'This claim is closed.');
            $order = array_search($step, self::DATED_STEPS, true);
            $previous = $order > 0 ? $claim->{self::DATED_STEPS[$order - 1]} : $claim->notified_on;
            if ($step === 'voucher_on') {
                $this->must($claim->status === 'Approved', 'Approve the claim before sending the voucher.');
                $previous = $claim->decided_on;
            } else {
                $this->must($step === 'signed_on' || $claim->status !== 'Approved', 'The claim has already been decided.');
            }
            $this->must($previous !== null, 'Finish the step before this one first.');
            $this->must($claim->{$step} === null, 'This step is already done.');
            $this->must($previous->toDateString() <= $date, 'This cannot be before '.$previous->format('d M Y').'.', 'date');

            $claim->update([$step => $date, ...$extra] + ($claim->status === 'Registered' && $step !== 'acknowledged_on' ? ['status' => 'Assessment'] : []));
            if ($step === 'report_on') {
                $claim->update(['excess' => $claim->policy->product->excessOn((float) $claim->assessed_amount)]);
                $this->reserveTo($claim, max(0, (float) $claim->assessed_amount - (float) $claim->excess - $claim->total('Payment')), 'Assessor report');
                $this->screening->run($claim);
            }
        });
    }

    /** The largest loss the director lets be settled without an assessor; 0 when it is off. */
    public static function fastLimit(int $institutionId): float
    {
        return round((float) InstitutionSetting::getValue($institutionId, Claim::FAST_LIMIT), 2);
    }

    /** A small loss is worked out from the papers alone. Somebody else still approves it. */
    public function settleFast(Claim $claim, string $date, float $loss, string $why): void
    {
        DB::transaction(function () use ($claim, $date, $loss, $why) {
            $claim = $this->lock($claim);
            $limit = self::fastLimit($claim->institution_id);
            $this->must($claim->isOpen() && $claim->status !== 'Approved', 'The claim has already been decided.');
            $this->must($limit > 0, 'Settling without an assessor is not switched on.');
            $this->must($claim->documents_on !== null, 'All documents have to be here first.');
            $this->must($claim->assessor_on === null && $claim->report_on === null, 'An assessor already has this claim.');
            $this->must($loss <= $limit, 'Without an assessor a loss can be TZS '.number_format($limit).' at most.', 'assessed_amount');
            $this->must($claim->documents_on->toDateString() <= $date, 'This cannot be before '.$claim->documents_on->format('d M Y').'.', 'date');

            $claim->update(['report_on' => $date, 'assessed_amount' => $loss, 'report_note' => $why, 'without_assessor' => true, 'status' => 'Assessment', 'excess' => $claim->policy->product->excessOn($loss)]);
            $this->reserveTo($claim, max(0, $loss - (float) $claim->excess - $claim->total('Payment')), 'Worked out without an assessor');
            $this->screening->run($claim);
        });
    }

    /** Change the money set aside when the picture changes. */
    public function reserve(Claim $claim, float $amount, ?string $note): void
    {
        DB::transaction(function () use ($claim, $amount, $note) {
            $claim = $this->lock($claim);
            $this->must($claim->isOpen(), 'This claim is closed.');
            $this->must($amount !== $claim->reserve(), 'The amount set aside is already that.', 'amount');
            $this->reserveTo($claim, $amount, $note);
        });
    }

    public function approve(Claim $claim, float $amount, ?string $note): void
    {
        DB::transaction(function () use ($claim, $amount, $note) {
            $claim = $this->lock($claim);
            $this->must(in_array($claim->status, ['Registered', 'Assessment'], true), 'This claim has already been decided.');
            $this->must($claim->report_on !== null, 'The assessor report has to come first.');
            $limit = min((float) $claim->assessed_amount, $this->limit($claim->policy, $claim->item_id, $claim->loss_on->toDateString()));
            $this->must($amount <= $limit, 'The amount is above TZS '.number_format($limit).', the assessed loss or the sum insured.', 'amount');

            $found = collect($this->screening->run($claim));
            $stop = $found->firstWhere('action', ClaimRule::STOP);
            $this->must($stop === null, 'A claim check stops this approval: '.($stop['text'] ?? ''));
            $this->must($found->isEmpty() || filled($note), 'The claim checks found something. Write why the claim is still approved.', 'note');

            $claim->update(['status' => 'Approved', 'approved_amount' => $amount, 'decided_on' => today(), 'decided_by' => Auth::id(), 'decision_note' => $note]);
            $this->reserveTo($claim, max(0, $this->payable($claim)), 'Approved amount');
            if ($this->payable($claim) <= 0) {
                $claim->update(['status' => 'Settled', 'closed_on' => today()]);
            }
        });
    }

    /** @param  string|null  $why  One of Claim::REFUSALS, for the letter. */
    public function reject(Claim $claim, string $reason, ?string $why = null): void
    {
        DB::transaction(function () use ($claim, $reason, $why) {
            $claim = $this->lock($claim);
            $this->must($claim->isOpen(), 'This claim is closed.');
            $this->must($claim->total('Payment') == 0, 'Part of this claim is already paid.');
            $claim->update(['status' => 'Rejected', 'decided_on' => today(), 'decided_by' => Auth::id(), 'decision_note' => $reason, 'closed_on' => today(),
                'refusal_reason' => $why, 'refused_on' => today(), 'refusal_told_on' => null, 'refusal_told_how' => null]);
            $this->reserveTo($claim, 0, 'Claim rejected');
        });
    }

    /** A rejected or settled claim that comes back starts again at the assessment. */
    public function reopen(Claim $claim, float $amount, string $reason): void
    {
        DB::transaction(function () use ($claim, $amount, $reason) {
            $claim = $this->lock($claim);
            $this->must(! $claim->isOpen(), 'This claim is still open.');
            $claim->update([
                'status' => 'Assessment', 'closed_on' => null, 'decided_on' => null, 'decided_by' => null, 'decision_note' => $reason, 'approved_amount' => null,
                'voucher_on' => null, 'signed_on' => null, 'assessor_on' => null, 'report_on' => null, 'assessed_amount' => null,
                'without_assessor' => false, 'refusal_reason' => null, 'refused_on' => null, 'refusal_told_on' => null, 'refusal_told_how' => null,
            ]);
            $this->reserveTo($claim, $amount, 'Opened again');
        });
    }

    /** @param  array{moved_on: string, amount: float|string, method: string, payee?: string|null, reference?: string|null, note?: string|null}  $data */
    public function pay(Claim $claim, array $data): ClaimMovement
    {
        return DB::transaction(function () use ($claim, $data) {
            $claim = $this->lock($claim);
            $this->must($claim->status === 'Approved' && $claim->signed_on !== null, 'The claim is paid after it is approved and the discharge voucher is signed.');
            $this->must($data['moved_on'] >= $claim->signed_on->toDateString(), 'The voucher was signed on '.$claim->signed_on->format('d M Y').'. Pay on that day or later.', 'moved_on');
            $left = $this->payable($claim);
            $this->must((float) $data['amount'] <= $left, 'Only TZS '.number_format($left, 2).' is left to pay.', 'amount');

            $payment = $this->move($claim, 'Payment', (float) $data['amount'], $data);
            if ($this->payable($claim) <= 0) {
                $claim->update(['status' => 'Settled', 'closed_on' => $data['moved_on']]);
            }

            return $payment;
        });
    }

    /**
     * A fee of an assessor or lawyer, or money that came back from salvage or from whoever caused the loss.
     *
     * @param  array{moved_on: string, amount: float|string, method: string, payee?: string|null, reference?: string|null, note?: string|null}  $data
     */
    public function record(Claim $claim, string $type, array $data): ClaimMovement
    {
        return DB::transaction(function () use ($claim, $type, $data) {
            $claim = $this->lock($claim);
            if ($type === 'Recovery') {
                $this->must(round($claim->total('Payment') + $claim->total('Fee') - $claim->total('Recovery'), 2) >= (float) $data['amount'], 'More cannot come back than was paid out.', 'amount');
            }

            return $this->move($claim, $type, (float) $data['amount'], $data);
        });
    }

    /** What is still to be paid of the approved amount. A reopened claim keeps what was paid before. */
    public function payable(Claim $claim): float
    {
        return round((float) $claim->approved_amount - $claim->total('Payment'), 2);
    }

    /** Bring the money set aside, and not paid yet, to an amount. */
    private function reserveTo(Claim $claim, float $amount, ?string $note): void
    {
        $change = round($amount - $claim->reserve(), 2);
        if ($change !== 0.0) {
            $this->move($claim, 'Reserve', $change, ['note' => $note]);
        }
    }

    /** @param  array<string, mixed>  $data */
    private function move(Claim $claim, string $type, float $amount, array $data = []): ClaimMovement
    {
        $movement = $claim->movements()->create([
            'moved_on' => today(), ...$data, 'institution_id' => $claim->institution_id, 'branch_id' => $claim->branch_id, 'type' => $type, 'amount' => $amount, 'created_by' => Auth::id(),
        ]);
        $this->reinsurance->follow($claim, $movement);
        $this->books->claim($movement->load('cessions', 'claim'));

        return $movement;
    }

    /** The most a claim can be: what the item, or everything on the policy, was insured for on the day of the loss. */
    private function limit(Policy $policy, ?int $itemId, string $lossOn): float
    {
        return round((float) $policy->items->filter(fn (PolicyItem $item) => $itemId ? $item->id === $itemId : $item->coveredOn($lossOn))->sum('sum_insured'), 2);
    }

    private function lock(Claim $claim): Claim
    {
        return Claim::lockForUpdate()->with('policy.items', 'policy.product', 'movements')->findOrFail($claim->id);
    }

    private function must(bool $condition, string $message, string $field = 'claim'): void
    {
        if (! $condition) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }
}
