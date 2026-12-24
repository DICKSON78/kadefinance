<?php

namespace App\Support;

use App\Models\Coa;

/**
 * Standard chart of accounts every institution starts with. The automatic
 * journals (see JournalPoster) rely on these codes being present.
 */
class ChartOfAccounts
{
    /** @var array<int, array{0: string, 1: string, 2: string, 3: string}> code, name, type, normal balance */
    public const ACCOUNTS = [
        ['1000', 'Cash in Hand', 'Asset', 'Debit'],
        ['1100', 'Bank Accounts', 'Asset', 'Debit'],
        ['1200', 'Petty Cash', 'Asset', 'Debit'],
        ['1300', 'Cash at Bank', 'Asset', 'Debit'],
        ['1400', 'Mobile Money', 'Asset', 'Debit'],
        ['1500', 'Loans Portfolio', 'Asset', 'Debit'],
        ['1510', 'Loan Loss Provision', 'Asset', 'Credit'],
        ['1520', 'VICOBA Group Loans', 'Asset', 'Debit'],
        ['1550', 'Savings Deposit Due', 'Asset', 'Debit'],
        ['1600', 'Fixed Deposit Accounts', 'Asset', 'Debit'],
        ['1700', 'Furniture & Equipment', 'Asset', 'Debit'],
        ['1800', 'Accumulated Depreciation', 'Asset', 'Credit'],
        ['1900', 'Prepaid Expenses', 'Asset', 'Debit'],
        ['2000', 'Client Savings Liab.', 'Liability', 'Credit'],
        ['2100', 'Fixed Deposit Liab.', 'Liability', 'Credit'],
        ['2200', 'Recurring Deposit Liab.', 'Liability', 'Credit'],
        ['2300', 'Accounts Payable', 'Liability', 'Credit'],
        ['2350', 'Salaries Payable', 'Liability', 'Credit'],
        ['2400', 'Accrued Interest Payable', 'Liability', 'Credit'],
        ['2500', 'Tax Payable', 'Liability', 'Credit'],
        ['2600', 'Bank Loans', 'Liability', 'Credit'],
        ['2700', 'Deposits from Members', 'Liability', 'Credit'],
        ['2710', 'VICOBA Member Shares', 'Liability', 'Credit'],
        ['2720', 'VICOBA Fund Surplus', 'Liability', 'Credit'],
        ['2800', 'Insurance Premiums Payable', 'Liability', 'Credit'],
        ['3000', 'Share Capital', 'Equity', 'Credit'],
        ['3100', 'Retained Earnings', 'Equity', 'Credit'],
        ['3200', 'Statutory Reserve', 'Equity', 'Credit'],
        ['3300', 'Capital Reserve', 'Equity', 'Credit'],
        ['4000', 'Interest Income – Loans', 'Income', 'Credit'],
        ['4100', 'Penalty Income', 'Income', 'Credit'],
        ['4200', 'Processing Fee Income', 'Income', 'Credit'],
        ['4300', 'Insurance Fee Income', 'Income', 'Credit'],
        ['4400', 'Interest on Savings', 'Income', 'Credit'],
        ['4500', 'Foreign Exchange Income', 'Income', 'Credit'],
        ['4600', 'Investment Income', 'Income', 'Credit'],
        ['5000', 'Interest on Deposits', 'Expense', 'Debit'],
        ['5100', 'Salaries & Wages', 'Expense', 'Debit'],
        ['5200', 'Staff Benefits', 'Expense', 'Debit'],
        ['5300', 'Office Rent', 'Expense', 'Debit'],
        ['5400', 'Utilities', 'Expense', 'Debit'],
        ['5500', 'Loan Loss Provision Exp', 'Expense', 'Debit'],
        ['5600', 'Depreciation', 'Expense', 'Debit'],
        ['5700', 'Marketing & Advertising', 'Expense', 'Debit'],
        ['5800', 'Professional Fees', 'Expense', 'Debit'],
        ['5900', 'Office Supplies', 'Expense', 'Debit'],
        ['6000', 'Travel & Transport', 'Expense', 'Debit'],
        ['6100', 'Insurance', 'Expense', 'Debit'],
        ['6150', 'Insurance Claims', 'Expense', 'Debit'],
        ['6200', 'Communication', 'Expense', 'Debit'],
        ['6300', 'Bank Charges', 'Expense', 'Debit'],
        ['6400', 'Tax Expense', 'Expense', 'Debit'],
        ['6500', 'Interest Expense', 'Expense', 'Debit'],
        ['6600', 'Audit & Accounting Fees', 'Expense', 'Debit'],
        ['6700', 'Miscellaneous Expense', 'Expense', 'Debit'],
    ];

    /**
     * Add the standard accounts an institution is missing. Accounts it already
     * has (matched by code) are left untouched.
     */
    public static function ensureFor(int $institutionId): int
    {
        $existing = Coa::withoutGlobalScopes()
            ->where('institution_id', $institutionId)
            ->pluck('code')
            ->all();

        $created = 0;
        foreach (self::ACCOUNTS as [$code, $name, $type, $normalBalance]) {
            if (in_array($code, $existing, true)) {
                continue;
            }

            Coa::create([
                'code' => $code,
                'name' => $name,
                'type' => $type,
                'normal_balance' => $normalBalance,
                'institution_id' => $institutionId,
                'is_active' => true,
            ]);
            $created++;
        }

        return $created;
    }
}
