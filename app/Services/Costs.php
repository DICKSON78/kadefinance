<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Coa;
use App\Models\Expense;
use App\Models\PrepaidCost;
use App\Models\SupplierBill;
use App\Models\SupplierPayment;
use App\Models\Vendor;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Money the office spends: at once, or as a bill that is paid later. Tax is kept back when the money leaves. */
class Costs
{
    public function __construct(private readonly JournalPoster $journals, private readonly ControlAccounts $control, private readonly Taxes $taxes, private readonly Prepaids $prepaids, private readonly Budgets $budgets) {}

    /** @param  array<string, mixed>  $data */
    public function expense(int $institutionId, array $data, ?int $userId): Expense
    {
        return DB::transaction(function () use ($institutionId, $data, $userId): Expense {
            $this->ensureNewReference($institutionId, $data['payment_method'], $data['reference_no'] ?? null, (bool) ($data['same_reference'] ?? false));
            $details = $this->details($institutionId, $data, 'payee');
            $kept = Taxes::keep((float) $data['amount'], $details['vat'], $details['withholding_rate'], $details['vat_kept_rate']);
            $expense = Expense::create([
                ...array_intersect_key($data, array_flip(['coa_id', 'amount', 'description', 'payee', 'expense_date', 'payment_method', 'reference_no', 'branch_id'])),
                ...$details, 'tax_withheld' => $kept['tax_withheld'], 'vat_withheld' => $kept['vat_withheld'], 'institution_id' => $institutionId, 'created_by' => $userId,
            ]);
            $expense->update(['journal_id' => $this->journals->post($this->journals->expense($expense))?->id]);
            $this->taxes->note($this->taxNote($expense, 'expense', $expense->id, (string) $expense->payee, $expense->expense_date->toDateString(), $kept, $expense->created_by));
            $this->spread($expense, 'expense', $expense->expense_date->toDateString());
            $this->ensureRoom($expense, $expense->expense_date);
            AuditLog::record('CREATE', $expense, $expense->reference_no, 'Expense TZS '.number_format((float) $expense->amount).': '.$expense->description);

            return $expense;
        });
    }

    /** @param  array<string, mixed>  $data */
    public function bill(int $institutionId, array $data, ?int $userId): SupplierBill
    {
        return DB::transaction(function () use ($institutionId, $data, $userId): SupplierBill {
            $bill = SupplierBill::create([
                ...array_intersect_key($data, array_flip(['supplier', 'bill_no', 'description', 'coa_id', 'amount', 'bill_date', 'due_date', 'branch_id', 'recurring_entry_id'])),
                ...$this->details($institutionId, $data, 'supplier'), 'institution_id' => $institutionId, 'created_by' => $userId,
            ]);
            $this->journals->post($this->journals->supplierBill($bill));
            $this->spread($bill, 'supplier_bill', $bill->bill_date->toDateString());
            $this->ensureRoom($bill, $bill->bill_date);
            AuditLog::record('CREATE', $bill, $bill->bill_no, "Bill from {$bill->supplier}, TZS ".number_format($bill->amount));

            return $bill;
        });
    }

    /** @param  array{amount: float|string, paid_on: string, payment_method: string, reference_no?: ?string, same_reference?: bool}  $data */
    public function pay(SupplierBill $bill, array $data, ?int $userId): SupplierPayment
    {
        return DB::transaction(function () use ($bill, $data, $userId): SupplierPayment {
            $bill = SupplierBill::whereKey($bill->id)->lockForUpdate()->firstOrFail();
            if ($data['amount'] > $bill->left()) {
                throw new \DomainException('Only TZS '.number_format($bill->left()).' is still owed on this bill.');
            }
            $this->ensureNewReference($bill->institution_id, $data['payment_method'], $data['reference_no'] ?? null, (bool) ($data['same_reference'] ?? false));

            // Each part paid carries its share of the VAT.
            $vat = $bill->amount > 0 ? round($bill->vat * (float) $data['amount'] / $bill->amount, 2) : 0.0;
            $kept = Taxes::keep((float) $data['amount'], $vat, $bill->withholding_rate, $bill->vat_kept_rate);
            $payment = $bill->payments()->create([
                ...array_intersect_key($data, array_flip(['amount', 'paid_on', 'payment_method', 'reference_no'])),
                'tax_withheld' => $kept['tax_withheld'], 'vat_withheld' => $kept['vat_withheld'], 'institution_id' => $bill->institution_id, 'created_by' => $userId,
            ]);
            $bill->update(['paid' => round($bill->paid + $payment->amount, 2)]);
            $this->journals->post($this->journals->supplierPayment($payment));
            $this->taxes->note($this->taxNote($bill, 'supplier_payment', $payment->id, $bill->supplier, $payment->paid_on->toDateString(), $kept, $userId));
            AuditLog::record('PAY', $bill, $bill->bill_no, "Paid {$bill->supplier} TZS ".number_format($payment->amount));

            return $payment;
        });
    }

    public function reverseExpense(Expense $expense, string $reason, int $userId): void
    {
        DB::transaction(function () use ($expense, $reason, $userId): void {
            $expense = Expense::whereKey($expense->id)->lockForUpdate()->firstOrFail();
            abort_if($expense->reversed_at !== null, 409, 'This expense has already been reversed.');

            if ($journal = $this->journals->existing('expense', $expense->id)) {
                $this->journals->post($this->journals->reversal($journal, 'expense_reversal', $expense->id, $reason, $userId));
            }
            $this->prepaids->stop('expense', $expense->id, $reason, $userId);
            $this->taxes->takeBack('expense', $expense->id, today()->toDateString());
            $expense->update(['reversed_at' => now(), 'reversal_reason' => $reason]);
            AuditLog::record('REVERSE', $expense, $expense->reference_no, 'Reversed expense TZS '.number_format((float) $expense->amount).': '.$reason);
        });
    }

    public function reverseBill(SupplierBill $bill, string $reason, int $userId): void
    {
        DB::transaction(function () use ($bill, $reason, $userId): void {
            $bill = SupplierBill::whereKey($bill->id)->lockForUpdate()->firstOrFail();
            abort_if($bill->loan_id !== null, 409, 'This bill is for the goods of a loan. Take the payout of the loan back instead.');
            abort_if($bill->reversed_at !== null || $bill->paid > 0, 409, 'A bill that was paid or already reversed cannot be reversed. Reverse its payment first.');

            if ($journal = $this->journals->existing('supplier_bill', $bill->id)) {
                $this->journals->post($this->journals->reversal($journal, 'supplier_bill_reversal', $bill->id, $reason, $userId));
            }
            $this->prepaids->stop('supplier_bill', $bill->id, $reason, $userId);
            $bill->update(['reversed_at' => now(), 'reversal_reason' => $reason]);
            AuditLog::record('REVERSE', $bill, $bill->bill_no, "Reversed the bill of {$bill->supplier}: ".$reason);
        });
    }

    /** The money came back, or was written on the wrong bill; the bill is owed again. */
    public function reversePayment(SupplierPayment $payment, string $reason, int $userId): void
    {
        DB::transaction(function () use ($payment, $reason, $userId): void {
            $bill = SupplierBill::whereKey($payment->supplier_bill_id)->lockForUpdate()->firstOrFail();
            $payment = SupplierPayment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            abort_if($payment->reversed_at !== null, 409, 'This payment has already been reversed.');

            if ($journal = $this->journals->existing('supplier_payment', $payment->id)) {
                $this->journals->post($this->journals->reversal($journal, 'supplier_payment_reversal', $payment->id, $reason, $userId));
            }
            $this->taxes->takeBack('supplier_payment', $payment->id, today()->toDateString());
            $payment->update(['reversed_at' => now(), 'reversal_reason' => $reason]);
            $bill->update(['paid' => round($bill->paid - $payment->amount, 2)]);
            AuditLog::record('REVERSE', $bill, $bill->bill_no, 'Reversed a payment of TZS '.number_format($payment->amount)." to {$bill->supplier}: ".$reason);
        });
    }

    private function ensureRoom(Expense|SupplierBill $of, CarbonInterface $day): void
    {
        if (Budgets::stops($of->institution_id) && $over = $this->budgets->overrun($of->institution_id, $of->coa_id, $of->branch_id, $day)) {
            throw new \DomainException($over.' The institution does not allow a cost above its budget. Raise the budget first.');
        }
    }

    /** The same slip of the bank or the phone written twice is the same money counted twice. */
    private function ensureNewReference(int $institutionId, string $method, ?string $reference, bool $isShared): void
    {
        $reference = trim((string) $reference);
        if ($method === 'Cash' || $reference === '' || $isShared) {
            return;
        }
        $expense = Expense::withoutGlobalScopes()->where('institution_id', $institutionId)->where('payment_method', $method)->where('reference_no', $reference)->whereNull('reversed_at')->first();
        $payment = $expense ? null : SupplierPayment::withoutGlobalScopes()->where('institution_id', $institutionId)->where('payment_method', $method)->where('reference_no', $reference)->whereNull('reversed_at')->first();
        if ($expense || $payment) {
            $what = $expense ? 'the expense "'.$expense->description.'" of '.$expense->expense_date->format('d M Y') : 'a payment to a supplier on '.$payment->paid_on->format('d M Y');
            throw ValidationException::withMessages(['reference_no' => "{$reference} is already on {$what}. If one payment covers both, say so on the form."]);
        }
    }

    /**
     * Who is paid, the receipt and the taxes, checked and made whole.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function details(int $institutionId, array $data, string $nameField): array
    {
        $this->control->ensureFree($institutionId, [$data['coa_id']]);
        $rules = $this->taxes->rules($institutionId);
        $isCost = Coa::withoutGlobalScopes()->whereKey($data['coa_id'])->value('type') === 'Expense';
        $vat = $isCost ? round((float) ($data['vat'] ?? 0), 2) : 0.0;
        if ($vat > round((float) $data['amount'] * Taxes::VAT_RATE / (100 + Taxes::VAT_RATE), 2) + 1) {
            throw ValidationException::withMessages(['vat' => 'VAT is at most '.Taxes::VAT_RATE.'/'.(100 + Taxes::VAT_RATE).' of the amount, for the amount includes it.']);
        }
        $kind = $isCost && isset(Taxes::KINDS[$data['withholding'] ?? '']) ? $data['withholding'] : null;
        $vatKind = $vat > 0 && $rules['vat_agent'] && isset(Taxes::VAT_KINDS[$data['vat_kept'] ?? '']) ? $data['vat_kept'] : null;
        $name = trim((string) ($data[$nameField] ?? ''));
        if (($kind || $vatKind) && $name === '') {
            throw ValidationException::withMessages([$nameField => 'Write who is paid, for the tax is kept back in their name.']);
        }

        $vendor = $name === '' ? null : Vendor::withoutGlobalScopes()->where('institution_id', $institutionId)->where('name', $name)->first();
        if (! $vendor && $nameField === 'supplier') {
            $vendor = Vendor::create(['institution_id' => $institutionId, 'name' => $name, 'for_loans' => false, 'payout_method' => 'Cash', 'is_active' => true]);
        }
        $tin = trim((string) ($data['tin'] ?? '')) ?: $vendor?->tin;
        if ($vendor && ! $vendor->tin && $tin) {
            $vendor->update(['tin' => $tin]);
        }

        return [
            'vendor_id' => $vendor?->id, 'tin' => $tin, 'receipt_no' => trim((string) ($data['receipt_no'] ?? '')) ?: null,
            'vat' => $vat, 'vat_claimed' => $vat > 0 && $rules['vat_registered'] && ($data['vat_claimed'] ?? false),
            'withholding' => $kind, 'withholding_rate' => $kind ? $rules['rates'][$kind] : 0,
            'vat_kept' => $vatKind, 'vat_kept_rate' => $vatKind ? $rules['vat_rates'][$vatKind] : 0,
            'spread_months' => $isCost ? max(1, (int) ($data['spread_months'] ?? 1)) : 1,
        ];
    }

    /**
     * @param  array{base: float, tax_withheld: float, vat_withheld: float}  $kept
     * @return array<string, mixed>
     */
    private function taxNote(Expense|SupplierBill $of, string $source, int $sourceId, string $payee, string $day, array $kept, ?int $userId): array
    {
        return $kept + [
            'institution_id' => $of->institution_id, 'source' => $source, 'source_id' => $sourceId, 'vendor_id' => $of->vendor_id, 'payee' => $payee, 'tin' => $of->tin, 'what_for' => $of->description,
            'withheld_on' => $day, 'created_by' => $userId, 'withholding' => $of->withholding, 'withholding_rate' => (float) $of->withholding_rate, 'vat_kept' => $of->vat_kept, 'vat_kept_rate' => (float) $of->vat_kept_rate,
        ];
    }

    private function spread(Expense|SupplierBill $of, string $source, string $day): void
    {
        if ($of->spread_months > 1) {
            $cost = PrepaidCost::create([
                'institution_id' => $of->institution_id, 'branch_id' => $of->branch_id, 'coa_id' => $of->coa_id, 'source' => $source, 'source_id' => $of->id, 'name' => $of->description,
                'amount' => $of->costAmount(), 'months' => $of->spread_months, 'starts_on' => CarbonImmutable::parse($day)->startOfMonth(), 'created_by' => $of->created_by,
            ]);
            // The months that have ended already are a cost at once.
            $this->prepaids->release($cost, CarbonImmutable::today()->startOfMonth()->subMonth(), $of->created_by);
        }
    }
}
