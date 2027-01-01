<?php

namespace App\Services\Insurance;

use App\Models\Insurance\Instalment;
use App\Models\Insurance\Policy;
use App\Models\Insurance\PolicyItem;
use App\Models\Insurance\Product;
use App\Models\Insurance\Transaction;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Takes a cover from quotation to policy, changes it while it runs, ends it and renews it. */
class Underwriting
{
    public function __construct(private Rating $rating, private Reinsurance $reinsurance, private Books $books) {}

    /**
     * Write or rewrite a quotation, price it, and send it to a director when an underwriter may not accept it alone.
     *
     * @param  array<string, mixed>  $data
     */
    public function quote(array $data, ?Policy $policy = null): Policy
    {
        return DB::transaction(function () use ($data, $policy) {
            $product = Product::findOrFail($data['product_id']);
            $start = CarbonImmutable::parse($data['starts_on']);
            $policy ??= new Policy(['institution_id' => Tenant::currentId(), 'created_by' => Auth::id()]);
            $institutionId = $policy->institution_id;

            $policy->fill([
                'quote_no' => $policy->quote_no ?? Numbers::next('ins_policies', 'quote_no', 'QUO', $institutionId),
                'product_id' => $product->id, 'customer_id' => $data['customer_id'], 'intermediary_id' => $data['intermediary_id'] ?? null, 'branch_id' => $data['branch_id'] ?? null,
                'renewed_from_id' => $policy->renewed_from_id ?? $data['renewed_from_id'] ?? null,
                'starts_on' => $start, 'months' => $data['months'], 'ends_on' => $start->addMonthsNoOverflow((int) $data['months'])->subDay(), 'instalments' => $data['instalments'],
                'vat_rate' => $product->vat_rate, 'levy_rate' => $product->levy_rate, 'stamp_duty' => $product->stamp_duty,
                'fac_reinsurer_id' => $data['fac_reinsurer_id'] ?? null, 'fac_rate' => $data['fac_reinsurer_id'] ?? null ? $data['fac_rate'] ?? 0 : 0,
                'fac_commission_rate' => $data['fac_reinsurer_id'] ?? null ? $data['fac_commission_rate'] ?? 0 : 0, 'notes' => $data['notes'] ?? null,
                'sum_insured' => collect($data['items'])->sum('sum_insured'), 'premium' => $this->rating->premium($product, $data['items'], (int) $data['months']),
                'decided_by' => null, 'decided_at' => null, 'decision_note' => null,
            ]);
            $policy->unsetRelation('intermediary');
            $policy->commission_rate = $policy->intermediary_id ? $policy->intermediary->commission_rate ?? $product->commission_rate : 0;
            $policy->save();

            $policy->items()->delete();
            foreach ($data['items'] as $item) {
                $policy->items()->create(['institution_id' => $institutionId, 'description' => $item['description'], 'identifier' => $item['identifier'] ?? null, 'sum_insured' => $item['sum_insured'], 'rate' => $item['rate']] + $this->vehicle($product, $item));
            }
            $policy->beneficiaries()->delete();
            foreach ($product->isLife() ? $data['beneficiaries'] ?? [] : [] as $person) {
                $policy->beneficiaries()->create(['institution_id' => $institutionId, 'name' => $person['name'], 'relationship' => $person['relationship'], 'phone' => $person['phone'] ?? null, 'share' => $person['share']]);
            }

            $policy->load('product', 'items', 'intermediary');
            $reasons = $this->rating->referralReasons($policy, $this->reinsurance->plan($policy));
            $policy->update(['referral' => $reasons ?: null, 'status' => $reasons ? 'Referred' : 'Quotation']);

            return $policy;
        });
    }

    public function decide(Policy $policy, bool $accept, ?string $note): void
    {
        DB::transaction(function () use ($policy, $accept, $note) {
            $policy = Policy::lockForUpdate()->findOrFail($policy->id);
            $this->must(in_array($policy->status, $accept ? ['Referred'] : ['Quotation', 'Referred', 'Approved'], true), 'This quotation has already been decided.');
            $policy->update(['status' => $accept ? 'Approved' : 'Declined', 'decided_by' => Auth::id(), 'decided_at' => now(), 'decision_note' => $note]);
        });
    }

    /** Turn an accepted quotation into a policy: it is numbered, charged, split into instalments and shared with reinsurers. */
    public function issue(Policy $quote): Policy
    {
        return DB::transaction(function () use ($quote) {
            $policy = Policy::lockForUpdate()->with('product', 'intermediary', 'items')->findOrFail($quote->id);
            $this->must(in_array($policy->status, ['Quotation', 'Approved'], true), $policy->status === 'Referred' ? 'A director has to approve this quotation first.' : 'Only an open quotation can be issued.');
            $this->must($policy->starts_on->gte(today()->subDays(30)), 'Cover may not start more than 30 days back. Change the start date first.');
            // A licence can expire or a treaty can end between the quotation and the policy.
            $reasons = $policy->status === 'Quotation' ? $this->rating->referralReasons($policy, $this->reinsurance->plan($policy)) : [];
            if ($reasons !== []) {
                $policy->update(['referral' => $reasons, 'status' => 'Referred']);

                return $policy;
            }

            $policy->items->each(fn (PolicyItem $item) => $this->onlyOnce($policy, $item->identifier, $item->chassis, $policy->starts_on->toDateString()));

            $policy->update([
                'status' => 'Active', 'policy_no' => Numbers::next('ins_policies', 'policy_no', 'POL', $policy->institution_id), 'issued_by' => Auth::id(), 'issued_at' => now(),
            ]);
            $policy->items()->update(['added_on' => $policy->starts_on]);

            $transaction = $this->charge($policy, $policy->renewed_from_id ? 'Renewal' : 'New', (float) $policy->premium, $policy->starts_on->toDateString(), (float) $policy->sum_insured, 'Premium for the whole period', stamp: true);
            $this->plan($policy, (float) $transaction->total);

            return $policy;
        });
    }

    /**
     * Add, remove or change items while the cover runs. The difference is charged or given back for the days left.
     *
     * @param  array{action: string, effective_on: string, item_id?: int|null, description?: string|null, identifier?: string|null, sum_insured?: float|string|null, rate?: float|string|null, note?: string|null}  $data
     */
    public function endorse(Policy $policy, array $data): Transaction
    {
        return DB::transaction(function () use ($policy, $data) {
            $policy = Policy::lockForUpdate()->with('product', 'transactions', 'items')->findOrFail($policy->id);
            $date = CarbonImmutable::parse($data['effective_on']);
            $this->must($policy->coversDate($date->toDateString()), 'The date is outside the cover.');
            $last = $policy->transactions->max('effective_from');
            $this->must($last === null || $date->gte($last), 'There is already a change from '.$last?->format('d M Y').'. Use that day or a later one.');

            $action = $data['action'];
            $active = $policy->items->whereNull('removed_on');
            $item = $action === 'add' ? null : $active->firstWhere('id', $data['item_id'] ?? null);
            $this->must($action === 'add' || $item !== null, 'Choose the item to change.');
            $this->must($action !== 'remove' || $active->count() > 1, 'This is the only item left. Cancel the policy instead.');

            $new = $action === 'remove' ? null : [
                'description' => $item?->description ?? $data['description'], 'identifier' => $item ? $item->identifier : $data['identifier'] ?? null,
                'sum_insured' => $data['sum_insured'], 'rate' => $data['rate'],
            ] + ($item ? $item->only([...PolicyItem::VEHICLE, ...PolicyItem::PAPERS]) : $this->vehicle($policy->product, $data));
            if ($action === 'add') {
                $this->onlyOnce($policy, $new['identifier'], $new['chassis'] ?? null, $date->toDateString());
            }
            $after = $active->reject(fn (PolicyItem $row) => $row->is($item))->map->only(['sum_insured', 'rate'])->when($new, fn ($rows) => $rows->push($new));
            $sumChange = round((float) $after->sum('sum_insured') - (float) $policy->sum_insured, 2);
            $premiumChange = $this->rating->premium($policy->product, $after, $policy->months) - $this->rating->premium($policy->product, $active, $policy->months);

            $limit = $policy->product->authority_limit;
            $needsDirector = $new && ((float) $new['rate'] < (float) $policy->product->rate || ($limit !== null && $sumChange > 0 && (float) $after->sum('sum_insured') > (float) $limit));
            $this->must(! $needsDirector || Gate::allows('ins.approve'), 'The new sum insured or rate is outside what an underwriter may accept. A director has to make this change.');

            $item?->update(['removed_on' => $date]);
            if ($new) {
                $policy->items()->create(['institution_id' => $policy->institution_id, 'added_on' => $date] + $new);
            }
            $text = match ($action) {
                'add' => "Added {$new['description']}",
                'remove' => "Removed {$item->description}",
                default => "Changed {$item->description}",
            };

            $unearned = $this->rating->unearned($policy, $date->subDay());
            $left = Rating::unexpired($policy->starts_on, $policy->ends_on, $date->subDay());
            // What is given back can never be more than what is still unearned.
            $premium = max(round($premiumChange * $left, 2), -$unearned);
            $policy->update(['sum_insured' => (float) $policy->sum_insured + $sumChange]);

            $transaction = $this->charge($policy, 'Endorsement', $premium, $date->toDateString(), $sumChange, trim($text.'. '.($data['note'] ?? ''), ' .'), $unearned);
            $this->adjustPlan($policy, (float) $transaction->total);

            return $transaction;
        });
    }

    /** End a policy early. Without a refund the company keeps the premium; a policy with a claim is never refunded. */
    public function cancel(Policy $policy, string $on, string $reason, bool $refund): Transaction
    {
        return DB::transaction(function () use ($policy, $on, $reason, $refund) {
            $policy = Policy::lockForUpdate()->with('product', 'transactions')->findOrFail($policy->id);
            $date = CarbonImmutable::parse($on);
            $this->must($policy->status === 'Active' && $policy->coversDate($on), 'The date is outside the cover.');
            $last = $policy->transactions->max('effective_from');
            $this->must($date->gte($last), 'The policy was changed from '.$last->format('d M Y').'. Cancel from that day or later.');
            $claims = $policy->claims()->whereNot('status', 'Rejected');
            $this->must(! (clone $claims)->whereDate('loss_on', '>=', $on)->exists(), 'There is a claim for a loss after this date.');
            $this->must(! $refund || ! $claims->exists(), 'This policy has a claim, so premium is not given back. Cancel it without a refund.');

            $unearned = $refund ? $this->rating->unearned($policy, $date->subDay()) : 0.0;
            $transaction = $this->charge($policy, 'Cancellation', -$unearned, $on, -(float) $policy->sum_insured, $reason);
            $policy->update(['status' => 'Cancelled', 'cancelled_on' => $on, 'cancel_reason' => $reason]);
            $this->adjustPlan($policy, (float) $transaction->total);
            // Nothing waits for a later day once the cover has ended.
            $policy->instalmentPlan()->reorder()->whereDate('due_on', '>', $on)->update(['due_on' => $on]);

            return $transaction;
        });
    }

    /** A quotation for the next period, with the same items at the same rates. */
    public function renew(Policy $policy): Policy
    {
        $this->must($policy->status === 'Active', 'Only a policy in force or expired can be renewed.');
        $this->must(! $policy->renewal()->exists(), 'This policy already has a renewal.');
        $start = $policy->ends_on->copy()->addDay();

        return $this->quote([
            ...$policy->only(['product_id', 'customer_id', 'intermediary_id', 'branch_id', 'instalments', 'fac_reinsurer_id', 'fac_rate', 'fac_commission_rate']),
            'months' => $policy->months, 'starts_on' => max($start, today())->toDateString(), 'renewed_from_id' => $policy->id,
            'items' => $policy->items->whereNull('removed_on')->map->only(['description', 'identifier', 'sum_insured', 'rate', ...PolicyItem::VEHICLE])->values()->all(),
            'beneficiaries' => $policy->beneficiaries->map->only(['name', 'relationship', 'phone', 'share'])->all(),
        ]);
    }

    /**
     * Write what identifies a vehicle, and the numbers the authority's system gave. Nothing here changes the premium.
     *
     * @param  array<string, mixed>  $data
     */
    public function vehiclePapers(Policy $policy, PolicyItem $item, array $data): void
    {
        DB::transaction(function () use ($policy, $item, $data) {
            $policy = Policy::lockForUpdate()->with('product')->findOrFail($policy->id);
            $this->must($policy->product->isMotor() && $item->removed_on === null, 'Only a vehicle that is covered has these papers.');
            if ($policy->status === 'Active') {
                $this->onlyOnce($policy, null, $data['chassis'] ?? null, max($policy->starts_on, today())->toDateString());
            }
            $item->update(collect($data)->only([...PolicyItem::VEHICLE, ...PolicyItem::PAPERS])->all());
        });
    }

    /** @param  array<string, mixed>  $item
     * @return array<string, mixed> */
    private function vehicle(Product $product, array $item): array
    {
        return $product->isMotor() ? collect(PolicyItem::VEHICLE)->mapWithKeys(fn (string $field) => [$field => filled($item[$field] ?? null) ? $item[$field] : null])->all() : [];
    }

    /** One vehicle is not covered twice at the same time, here or under another customer. */
    private function onlyOnce(Policy $policy, ?string $plate, ?string $chassis, string $from): void
    {
        [$plate, $chassis] = [PolicyItem::plain($plate), PolicyItem::plain($chassis)];
        if (! $policy->product->isMotor() || ($plate === '' && $chassis === '')) {
            return;
        }
        $same = fn (string $column): string => "REPLACE(REPLACE(UPPER({$column}), ' ', ''), '-', '') = ?";
        $other = PolicyItem::where('institution_id', $policy->institution_id)->whereNot('policy_id', $policy->id)->whereNull('removed_on')
            ->whereHas('policy', fn ($query) => $query->where('status', 'Active')->whereDate('ends_on', '>=', $from)->whereDate('starts_on', '<=', $policy->ends_on)->whereHas('product', fn ($product) => $product->where('class', 'Motor')))
            ->where(fn ($query) => $query->when($plate !== '', fn ($any) => $any->orWhereRaw($same('identifier'), [$plate]))->when($chassis !== '', fn ($any) => $any->orWhereRaw($same('chassis'), [$chassis])))
            ->with('policy')->first();
        $this->must($other === null, ($other && $plate !== '' && PolicyItem::plain($other->identifier) === $plate ? $other->identifier : 'This chassis number')." is already covered by {$other?->policy->policy_no} until {$other?->policy->ends_on->format('d M Y')}.");
    }

    private function charge(Policy $policy, string $type, float $premium, string $from, float $sumChange, string $text, float $unearned = 0, bool $stamp = false): Transaction
    {
        $credit = $premium < 0 || $type === 'Cancellation';
        $transaction = $policy->transactions()->create([
            'institution_id' => $policy->institution_id, 'branch_id' => $policy->branch_id, 'type' => $type,
            'note_no' => Numbers::next('ins_transactions', 'note_no', $credit ? 'CN' : 'DN', $policy->institution_id),
            'booked_on' => today(), 'effective_from' => $from, 'effective_to' => $policy->ends_on, 'sum_insured_change' => $sumChange,
            'description' => $text, 'created_by' => Auth::id(), ...$this->rating->charges($policy, $premium, $stamp),
        ]);
        $this->reinsurance->cede($policy, $transaction, $unearned);
        $this->books->premium($transaction->load('cessions', 'policy'));

        return $transaction;
    }

    /** Equal monthly instalments from the first day of cover; the last one takes the cents left over. */
    private function plan(Policy $policy, float $total): void
    {
        $each = round($total / $policy->instalments, 2);
        for ($number = 0; $number < $policy->instalments; $number++) {
            $policy->instalmentPlan()->create([
                'institution_id' => $policy->institution_id, 'due_on' => $policy->starts_on->copy()->addMonthsNoOverflow($number),
                'amount' => $number === $policy->instalments - 1 ? round($total - $each * $number, 2) : $each,
            ]);
        }
    }

    /** More premium is due at once. Less premium comes off the last instalments first. */
    private function adjustPlan(Policy $policy, float $change): void
    {
        if ($change > 0) {
            $policy->instalmentPlan()->create(['institution_id' => $policy->institution_id, 'due_on' => today(), 'amount' => $change]);

            return;
        }

        $left = -$change;
        foreach ($policy->instalmentPlan()->reorder()->orderByDesc('due_on')->orderByDesc('id')->get() as $row) {
            /** @var Instalment $row */
            if ($left <= 0) {
                break;
            }
            $cut = min($left, (float) $row->amount);
            $row->update(['amount' => round((float) $row->amount - $cut, 2)]);
            $left = round($left - $cut, 2);
        }
        $policy->instalmentPlan()->reorder()->where('amount', 0)->delete();
    }

    private function must(bool $condition, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['policy' => $message]);
        }
    }
}
