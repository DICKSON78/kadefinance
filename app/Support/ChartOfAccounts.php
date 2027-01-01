<?php

namespace App\Support;

use App\Models\Coa;
use App\Models\Institution;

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
        ['1521', 'VICOBA Groups: Money Boxes', 'Asset', 'Debit'],
        ['1522', 'VICOBA Groups: Bank Accounts', 'Asset', 'Debit'],
        ['1523', 'VICOBA Groups: Phone Accounts', 'Asset', 'Debit'],
        ['1530', 'Overdrafts of Clients', 'Asset', 'Debit'],
        ['1540', 'Interest Earned, Not Received', 'Asset', 'Debit'],
        ['1550', 'Savings Deposit Due', 'Asset', 'Debit'],
        ['1600', 'Fixed Deposit Accounts', 'Asset', 'Debit'],
        ['1700', 'Furniture & Equipment', 'Asset', 'Debit'],
        ['1710', 'Computers', 'Asset', 'Debit'],
        ['1720', 'Office Equipment', 'Asset', 'Debit'],
        ['1730', 'Motor Vehicles', 'Asset', 'Debit'],
        ['1740', 'Buildings', 'Asset', 'Debit'],
        ['1790', 'Other Office Assets', 'Asset', 'Debit'],
        ['1800', 'Accumulated Depreciation', 'Asset', 'Credit'],
        ['1810', 'Depreciation of Computers', 'Asset', 'Credit'],
        ['1820', 'Depreciation of Office Equipment', 'Asset', 'Credit'],
        ['1830', 'Depreciation of Motor Vehicles', 'Asset', 'Credit'],
        ['1840', 'Depreciation of Buildings', 'Asset', 'Credit'],
        ['1890', 'Depreciation of Other Assets', 'Asset', 'Credit'],
        ['1900', 'Prepaid Expenses', 'Asset', 'Debit'],
        ['1950', 'Staff Advances', 'Asset', 'Debit'],
        ['1970', 'VAT to Claim', 'Asset', 'Debit'],
        ['1990', 'Between Branches', 'Asset', 'Debit'],
        ['2000', 'Client Savings Liab.', 'Liability', 'Credit'],
        ['2100', 'Fixed Deposit Liab.', 'Liability', 'Credit'],
        ['2200', 'Recurring Deposit Liab.', 'Liability', 'Credit'],
        ['2300', 'Accounts Payable', 'Liability', 'Credit'],
        ['2310', 'Suppliers Payable', 'Liability', 'Credit'],
        ['2380', 'Security Deposits of Borrowers', 'Liability', 'Credit'],
        ['2350', 'Salaries Payable', 'Liability', 'Credit'],
        ['2390', 'Unclaimed Savings', 'Liability', 'Credit'],
        ['2400', 'Accrued Interest Payable', 'Liability', 'Credit'],
        ['2450', 'Interest Received in Advance', 'Liability', 'Credit'],
        ['2500', 'Tax Payable', 'Liability', 'Credit'],
        ['2510', 'Withholding Tax on Interest', 'Liability', 'Credit'],
        ['2520', 'Withholding Tax Payable', 'Liability', 'Credit'],
        ['2530', 'Withheld VAT Payable', 'Liability', 'Credit'],
        ['2540', 'Excise Duty Payable', 'Liability', 'Credit'],
        ['2550', 'VAT Payable', 'Liability', 'Credit'],
        ['2560', 'Income Tax Payable', 'Liability', 'Credit'],
        ['2600', 'Bank Loans', 'Liability', 'Credit'],
        ['2650', 'Owed to Lending Partners', 'Liability', 'Credit'],
        ['2660', 'Dividends Owed to Members', 'Liability', 'Credit'],
        ['2670', 'Commissions Owed', 'Liability', 'Credit'],
        ['2680', 'Loss Cover Held from Partners', 'Liability', 'Credit'],
        ['2700', 'Deposits from Members', 'Liability', 'Credit'],
        ['2710', 'VICOBA Member Shares', 'Liability', 'Credit'],
        ['2720', 'VICOBA Fund Surplus', 'Liability', 'Credit'],
        ['2730', 'VICOBA Money Borrowed', 'Liability', 'Credit'],
        ['2800', 'Insurance Premiums Payable', 'Liability', 'Credit'],
        ['3000', 'Share Capital', 'Equity', 'Credit'],
        ['3100', 'Retained Earnings', 'Equity', 'Credit'],
        ['3200', 'Statutory Reserve', 'Equity', 'Credit'],
        ['3300', 'Capital Reserve', 'Equity', 'Credit'],
        ['3900', 'Opening Balances', 'Equity', 'Credit'],
        ['4000', 'Interest Income – Loans', 'Income', 'Credit'],
        ['4050', 'Overdraft Interest Income', 'Income', 'Credit'],
        ['4100', 'Penalty Income', 'Income', 'Credit'],
        ['4200', 'Processing Fee Income', 'Income', 'Credit'],
        ['4300', 'Insurance Fee Income', 'Income', 'Credit'],
        ['4400', 'Interest on Savings', 'Income', 'Credit'],
        ['4500', 'Foreign Exchange Income', 'Income', 'Credit'],
        ['4600', 'Investment Income', 'Income', 'Credit'],
        ['4650', 'Recovered from Written-off Loans', 'Income', 'Credit'],
        ['4700', 'Gain on Asset Disposal', 'Income', 'Credit'],
        ['4710', 'Gain on Loans Sold', 'Income', 'Credit'],
        ['5000', 'Interest on Deposits', 'Expense', 'Debit'],
        ['5100', 'Salaries & Wages', 'Expense', 'Debit'],
        ['5200', 'Staff Benefits', 'Expense', 'Debit'],
        ['5300', 'Office Rent', 'Expense', 'Debit'],
        ['5400', 'Utilities', 'Expense', 'Debit'],
        ['5500', 'Loan Loss Provision Exp', 'Expense', 'Debit'],
        ['5600', 'Depreciation', 'Expense', 'Debit'],
        ['5700', 'Marketing & Advertising', 'Expense', 'Debit'],
        ['5750', 'Commission for Loans Brought', 'Expense', 'Debit'],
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
        ['6800', 'Loss on Asset Disposal', 'Expense', 'Debit'],
        ['6810', 'Loss on Loans Sold', 'Expense', 'Debit'],
        ['6820', 'Foreign Exchange Loss', 'Expense', 'Debit'],
        ['6860', 'Loan Corrections and Goodwill', 'Expense', 'Debit'],
        ['6850', 'Cash Shortages and Surpluses', 'Expense', 'Debit'],
    ];

    /** Added for insurance companies only. */
    public const INSURANCE_ACCOUNTS = [
        ['1560', 'Premiums Receivable', 'Asset', 'Debit'],
        ['1570', "Reinsurers' Share of Claims", 'Asset', 'Debit'],
        ['1580', "Reinsurers' Share of Unearned Premium", 'Asset', 'Debit'],
        ['1590', 'Deferred Commission Cost', 'Asset', 'Debit'],
        ['2810', 'Commission Payable', 'Liability', 'Credit'],
        ['2820', 'Due to Reinsurers', 'Liability', 'Credit'],
        ['2830', 'VAT Payable on Premium', 'Liability', 'Credit'],
        ['2840', 'Insurance Levy and Stamp Duty Payable', 'Liability', 'Credit'],
        ['2850', 'Unearned Premium Reserve', 'Liability', 'Credit'],
        ['2860', 'Outstanding Claims', 'Liability', 'Credit'],
        ['2870', 'Claims Not Reported Yet (IBNR)', 'Liability', 'Credit'],
        ['2880', 'Deferred Reinsurance Commission', 'Liability', 'Credit'],
        ['4800', 'Gross Written Premium', 'Income', 'Credit'],
        ['4810', 'Change in Unearned Premium', 'Income', 'Credit'],
        ['4820', 'Premium Ceded to Reinsurers', 'Income', 'Credit'],
        ['4830', 'Reinsurance Commission', 'Income', 'Credit'],
        ['7000', 'Claims Incurred', 'Expense', 'Debit'],
        ['7010', "Reinsurers' Share of Claims Incurred", 'Expense', 'Debit'],
        ['7020', 'Salvage and Recoveries', 'Expense', 'Debit'],
        ['7030', 'Claims Handling Costs', 'Expense', 'Debit'],
        ['7040', 'Change in Claims Not Reported Yet', 'Expense', 'Debit'],
        ['7100', 'Commission to Agents and Brokers', 'Expense', 'Debit'],
    ];

    /** @return list<string> Codes of the accounts the system posts to. */
    public static function codes(): array
    {
        return array_column([...self::ACCOUNTS, ...self::INSURANCE_ACCOUNTS], 0);
    }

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
        $insurer = Institution::withoutGlobalScopes()->find($institutionId)?->isInsurer() ?? false;
        foreach ([...self::ACCOUNTS, ...($insurer ? self::INSURANCE_ACCOUNTS : [])] as [$code, $name, $type, $normalBalance]) {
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
