<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Coa;
use App\Models\Document;
use App\Models\Loan;
use App\Models\LoanAdjustment;
use App\Models\LoanGood;
use App\Models\LoanProduct;
use App\Models\SupplierBill;
use App\Models\User;
use App\Models\Vendor;
use App\Support\Tenant;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Loans that give goods: the seller is paid instead of the borrower, and somebody confirms that the goods arrived. */
class GoodsLoans
{
    public const MONEY = 'Money';

    public const GOODS = 'Goods';

    /** What a product may give. */
    public const PRODUCT_GIVES = ['Any' => 'Money or goods', self::MONEY => 'Money only', self::GOODS => 'Goods only, paid to the seller'];

    /** The seller gives the goods now and is paid later, as one of our bills. */
    public const LATER = 'On_Credit';

    /** @return array<string, list<mixed>> */
    public static function rules(): array
    {
        return [
            'gives' => ['nullable', Rule::in([self::MONEY, self::GOODS])],
            'vendor_id' => ['nullable', 'required_if:gives,'.self::GOODS, Tenant::exists('vendors')],
            'goods' => ['nullable', 'required_if:gives,'.self::GOODS, 'array', 'max:20'],
            'goods.*.description' => ['required', 'string', 'max:255'],
            'goods.*.quantity' => ['required', 'numeric', 'min:0.01', 'max:100000'],
            'goods.*.unit_price' => ['required', 'numeric', 'min:1', 'max:100000000000'],
            'goods.*.serial_no' => ['nullable', 'string', 'max:100'],
        ];
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return ['vendor_id' => 'seller', 'goods.*.description' => 'item', 'goods.*.quantity' => 'number of items', 'goods.*.unit_price' => 'price'];
    }

    /**
     * Checks what the application says about goods and gives back the columns of the loan.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function columns(array $data, ?LoanProduct $product): array
    {
        $gives = $data['gives'] ?? ($product?->gives === self::GOODS ? self::GOODS : self::MONEY);
        if ($product && $product->gives !== 'Any' && $product->gives !== $gives) {
            throw ValidationException::withMessages(['gives' => $product->name.' gives '.($product->gives === self::GOODS ? 'goods. Choose the seller and the goods.' : 'money only.')]);
        }
        if ($gives === self::MONEY) {
            return ['gives' => self::MONEY, 'vendor_id' => null];
        }
        $vendor = Vendor::where('is_active', true)->find($data['vendor_id'] ?? null) ?? throw ValidationException::withMessages(['vendor_id' => 'Choose a seller we still work with.']);
        $worth = $this->worth($data['goods'] ?? []);
        if ($worth <= 0) {
            throw ValidationException::withMessages(['goods' => 'Write the goods and their price.']);
        }
        if ((float) $data['applied_amount'] > $worth) {
            throw ValidationException::withMessages(['applied_amount' => 'The goods cost TZS '.number_format($worth).'. The loan cannot be more than that.']);
        }
        if ($data['refinances_loan_id'] ?? null) {
            throw ValidationException::withMessages(['refinances_loan_id' => 'A loan of goods is paid to the seller, so it cannot clear another loan.']);
        }

        // The money goes to the seller, so their account is the one to be compared with at payout.
        return ['gives' => self::GOODS, 'vendor_id' => $vendor->id, ...$vendor->place()];
    }

    /** @param  list<array<string, mixed>>|Collection<int, LoanGood>  $goods */
    public function worth(array|Collection $goods): float
    {
        return round((float) collect($goods)->sum(fn (array|LoanGood $one) => $one instanceof LoanGood ? $one->total() : round((float) $one['quantity'] * (float) $one['unit_price'], 2)), 2);
    }

    /** @param  list<array<string, mixed>>  $goods */
    public function write(Loan $loan, array $goods): void
    {
        $loan->goods()->delete();
        foreach ($loan->gives === self::GOODS ? $goods : [] as $one) {
            $loan->goods()->create(['institution_id' => $loan->institution_id, 'description' => $one['description'], 'quantity' => $one['quantity'], 'unit_price' => $one['unit_price'], 'serial_no' => $one['serial_no'] ?? null]);
        }
        $loan->unsetRelation('goods');
    }

    /** What the borrower pays the seller out of their own pocket. */
    public function byBorrower(Loan $loan): float
    {
        return max(0, round($this->worth($loan->goods) - ((float) ($loan->approved_amount ?? $loan->applied_amount) - $loan->deductions()), 2));
    }

    /** The seller waits for the money: it becomes one of our bills. The journal of the payout already says that we owe it. */
    public function owe(Loan $loan, Carbon $date, float $amount, int $userId, ?LoanAdjustment $part = null): SupplierBill
    {
        $vendor = $loan->vendor ?? throw new \DomainException('Only the seller of goods can be paid later.');
        $bill = SupplierBill::create([
            'institution_id' => $loan->institution_id, 'branch_id' => $loan->branch_id, 'vendor_id' => $vendor->id, 'loan_id' => $loan->id, 'loan_adjustment_id' => $part?->id,
            'coa_id' => Coa::where('institution_id', $loan->institution_id)->where('code', JournalPoster::SUPPLIERS_PAYABLE)->value('id'), 'supplier' => $vendor->name,
            'bill_no' => $loan->loan_no.($part ? '-'.$part->id : ''), 'description' => 'Goods for '.$loan->client?->full_name, 'amount' => $amount,
            'bill_date' => $date->toDateString(), 'due_date' => $date->copy()->addDays(30)->toDateString(), 'created_by' => $userId,
        ]);
        AuditLog::record('CREATE', $bill, $bill->bill_no, 'Owed to '.$vendor->name.' for goods, TZS '.number_format($amount));

        return $bill;
    }

    /** The payout is taken back, so nothing is owed to the seller for it. */
    public function takeBack(Loan $loan, string $reason, ?LoanAdjustment $part = null): void
    {
        foreach (SupplierBill::where('loan_id', $loan->id)->where('loan_adjustment_id', $part?->id)->whereNull('reversed_at')->lockForUpdate()->get() as $bill) {
            if ($bill->paid > 0) {
                throw new \DomainException($bill->supplier.' was already paid TZS '.number_format($bill->paid).' for these goods. Get that money back first.');
            }
            $bill->update(['reversed_at' => now(), 'reversal_reason' => $reason]);
        }
        if (! $part && $loan->goods()->whereNotNull('delivered_on')->exists()) {
            throw new \DomainException('Goods of this loan were already delivered. The payout can be taken back only when they are returned to the seller.');
        }
    }

    /**
     * Somebody who did not pay the seller saw that the borrower has the goods.
     *
     * @param  array{goods: list<int|string>, delivered_on: string, received_by: string, delivery_note?: ?string}  $data
     * @param  list<UploadedFile>  $photos
     */
    public function deliver(Loan $loan, array $data, User $by, array $photos = []): void
    {
        if (! $loan->isRunning()) {
            throw new \DomainException('Goods are confirmed after the seller is paid.');
        }
        if ($loan->disbursed_by === $by->id) {
            throw new \DomainException('You paid the seller yourself. Somebody else has to see that the goods arrived.');
        }
        DB::transaction(function () use ($loan, $data, $by, $photos): void {
            $goods = LoanGood::where('loan_id', $loan->id)->whereKey($data['goods'])->whereNull('delivered_on')->lockForUpdate()->get();
            if ($goods->isEmpty()) {
                throw new \DomainException('These goods were already confirmed.');
            }
            foreach ($goods as $one) {
                $one->update(['delivered_on' => $data['delivered_on'], 'received_by' => $data['received_by'], 'delivery_note' => $data['delivery_note'] ?? null, 'delivered_by' => $by->id]);
            }
            foreach ($photos as $photo) {
                Document::attach($loan, $photo, Document::GOODS);
            }
            AuditLog::record('CONFIRM', $loan, $loan->loan_no, 'Goods received by '.$data['received_by'].': '.$goods->pluck('description')->implode(', '));
        });
    }

    public function returned(LoanGood $good, string $reason, User $by): void
    {
        DB::transaction(function () use ($good, $reason): void {
            $good = LoanGood::whereKey($good->id)->lockForUpdate()->firstOrFail();
            if (! $good->delivered_on) {
                throw new \DomainException('These goods were not confirmed.');
            }
            if ($good->collateral?->status === 'Active') {
                throw new \DomainException('This item is held as collateral. Release it first.');
            }
            $good->update(['delivered_on' => null, 'received_by' => null, 'delivery_note' => null, 'delivered_by' => null]);
            AuditLog::record('REVERSE', $good->loan, $good->loan->loan_no, $good->description.' is no longer with the borrower: '.$reason);
        });
    }

    /** The goods themselves stand behind the loan until it is repaid. */
    public function hold(LoanGood $good, int $typeId, User $by): void
    {
        DB::transaction(function () use ($good, $typeId, $by): void {
            $good = LoanGood::whereKey($good->id)->lockForUpdate()->firstOrFail();
            $loan = $good->loan;
            if ($good->collateral?->status === 'Active') {
                throw new \DomainException('This item is already held.');
            }
            if (! in_array($loan->status, ['Pending', 'Approved', 'Disbursed', 'Active'], true)) {
                throw new \DomainException('This loan is over.');
            }
            $held = $loan->collaterals()->create(['collateral_type_id' => $typeId, 'description' => mb_substr(implode(', ', array_filter([(float) $good->quantity.' × '.$good->description, $good->serial_no])), 0, 500), 'value' => $good->total(),
                'valuation_date' => today()->toDateString(), 'document_ref' => $good->serial_no, 'status' => 'Active', 'institution_id' => $loan->institution_id, 'branch_id' => $loan->branch_id, 'created_by' => $by->id]);
            $good->update(['collateral_id' => $held->id]);
            AuditLog::record('CREATE', $held, $loan->loan_no, 'Goods of the loan are held as collateral: '.$good->description);
        });
    }
}
