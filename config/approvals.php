<?php

/*
|--------------------------------------------------------------------------
| Work that can need a second person
|--------------------------------------------------------------------------
| Route name => what it is called. An institution chooses which of these it
| wants checked, and above what amount (see App\Services\Approvals). The route
| must carry the `second` middleware, after its `can:`.
|
| amount  the form field that holds the money; without it, every use is checked.
| for     'lenders' or 'insurers', when only that kind of institution has it.
| always  nobody may do it alone, whatever the institution chose.
| asleep  the same, on a savings account that nobody used for a long time.
*/

return [
    'vicoba.shareout.execute' => ['label' => 'Share out the money of a VICOBA group', 'for' => 'lenders'],
    'vicoba.members.leave' => ['label' => 'Let a VICOBA member leave and pay their shares', 'for' => 'lenders'],
    'vicoba.shares.withdraw' => ['label' => 'Pay back shares of a VICOBA member', 'for' => 'lenders'],
    'vicoba.loans.writeoff' => ['label' => 'Write off a loan of a VICOBA group', 'for' => 'lenders'],
    'vicoba.social.help' => ['label' => 'Pay from the social fund of a VICOBA group', 'amount' => 'amount', 'for' => 'lenders'],
    'vicoba.money.store' => ['label' => 'Other money in or out of a VICOBA group', 'amount' => 'amount', 'for' => 'lenders'],
    'loans.writeoff' => ['label' => 'Write off a loan', 'for' => 'lenders'],
    'loans.restructure.store' => ['label' => 'Restructure a loan', 'for' => 'lenders'],
    'loans.waive' => ['label' => 'Waive interest, charges or part of a loan', 'amount' => 'amount', 'for' => 'lenders'],
    'loans.respread' => ['label' => 'Give late amounts new dates', 'for' => 'lenders'],
    'loans.correct' => ['label' => 'Add missing principal to a loan', 'amount' => 'amount', 'for' => 'lenders'],
    'loans.chargeback' => ['label' => 'Record a payment the bank took back', 'amount' => 'amount', 'for' => 'lenders'],
    'loans.adjustments.cancel' => ['label' => 'Take a change of a loan back', 'for' => 'lenders'],
    'loans.undo_payout' => ['label' => 'Take the payout of a loan back', 'for' => 'lenders'],
    'loans.undo_write_off' => ['label' => 'Take a write-off back', 'for' => 'lenders'],
    'loans.pause.store' => ['label' => 'Pause the payments of a loan', 'for' => 'lenders'],
    'loans.pauses.store' => ['label' => 'Pause the payments of many loans', 'for' => 'lenders'],
    'loans.recoveries.reverse' => ['label' => 'Reverse money recovered on a written-off loan', 'for' => 'lenders'],
    'loans.collaterals.sell' => ['label' => 'Sell collateral', 'amount' => 'price', 'for' => 'lenders'],
    'loans.collateral_sales.reverse' => ['label' => 'Reverse a sale of collateral', 'for' => 'lenders'],
    'loans.credit_lines.change' => ['label' => 'Change the limit of a credit line', 'amount' => 'limit_amount', 'for' => 'lenders'],
    'loans.vendors.update' => ['label' => 'Change a seller of goods or where they are paid', 'for' => 'lenders'],
    'loans.originators.pay' => ['label' => 'Pay commission to whoever brought loans', 'amount' => 'amount', 'for' => 'lenders'],
    'loans.originators.reverse' => ['label' => 'Reverse a commission payment', 'for' => 'lenders'],
    'loans.payment_files.store' => ['label' => 'Record payments from a file', 'for' => 'lenders'],
    'loans.guarantees.take' => ['label' => 'Take held savings to pay a loan', 'amount' => 'amount', 'for' => 'lenders'],
    'loans.refunds.store' => ['label' => 'Give money back to a borrower', 'amount' => 'amount', 'for' => 'lenders'],
    'loans.refunds.reverse' => ['label' => 'Reverse money given back to a borrower', 'for' => 'lenders'],
    'accounting.partners.claim' => ['label' => 'Claim loss cover from a lending partner', 'for' => 'lenders'],
    'accounting.sold_loans.store' => ['label' => 'Sell loans to an investor', 'for' => 'lenders'],
    'accounting.sold_loans.back' => ['label' => 'Buy a loan back from an investor', 'for' => 'lenders'],
    'accounting.partners.pay' => ['label' => 'Record money of a lending partner', 'amount' => 'amount', 'for' => 'lenders'],
    'loans.repayments.reverse' => ['label' => 'Reverse a repayment', 'for' => 'lenders'],
    'savings.withdraw' => ['label' => 'Savings withdrawal', 'amount' => 'amount', 'for' => 'lenders', 'asleep' => true],
    'savings.transfer.post' => ['label' => 'Transfer between savings accounts', 'amount' => 'amount', 'for' => 'lenders', 'asleep' => true],
    'savings.close' => ['label' => 'Close a savings account', 'for' => 'lenders', 'asleep' => true],
    'savings.pay_loan' => ['label' => 'Pay a loan from savings', 'amount' => 'amount', 'for' => 'lenders', 'asleep' => true],
    'savings.owners' => ['label' => 'Change who owns an account or signs for it', 'for' => 'lenders', 'always' => true],
    'savings.unblock' => ['label' => 'Take the block off a savings account', 'for' => 'lenders', 'always' => true],
    'savings.wake' => ['label' => 'Use an account again that nobody used', 'for' => 'lenders', 'always' => true],
    'savings.give_back' => ['label' => 'Give unclaimed savings back to the owner', 'for' => 'lenders', 'always' => true],
    'savings.interest.undo' => ['label' => 'Undo interest posted to savers', 'for' => 'lenders'],
    'savings.fixed_deposits.close' => ['label' => 'Close a fixed deposit', 'for' => 'lenders'],
    'savings.fixed_deposits.cancel' => ['label' => 'Cancel a fixed deposit opened by mistake', 'for' => 'lenders'],
    'savings.recurring_deposits.close' => ['label' => 'Close a recurring deposit', 'for' => 'lenders'],
    'savings.recurring_deposits.undo' => ['label' => 'Take back a contribution to a deposit', 'for' => 'lenders'],
    'savings.estate.pay' => ['label' => 'Pay the heirs of a client who died', 'for' => 'lenders', 'always' => true],
    'savings.estate.undo' => ['label' => 'Take back the death of a client', 'for' => 'lenders', 'always' => true],
    'savings.overdraft' => ['label' => 'Overdraft on a savings account', 'amount' => 'overdraft_limit', 'for' => 'lenders'],
    'savings.reverse' => ['label' => 'Reverse a savings movement', 'for' => 'lenders'],
    'savings.shares.sell' => ['label' => 'Give shares back', 'for' => 'lenders'],
    'savings.shares.reverse' => ['label' => 'Reverse a share movement', 'for' => 'lenders'],
    'savings.dividends.approve' => ['label' => 'Approve a dividend', 'for' => 'lenders'],
    'accounting.loan_fund.withdraw' => ['label' => 'Take money out of the loan fund', 'amount' => 'amount', 'for' => 'lenders'],
    'ins.receipts.reverse' => ['label' => 'Reverse a premium receipt', 'for' => 'insurers'],
    'accounting.money.in' => ['label' => 'Put money into an account', 'amount' => 'amount'],
    'accounting.money.out' => ['label' => 'Take money out of the institution', 'amount' => 'amount'],
    'accounting.money.between' => ['label' => 'Move money between own accounts', 'amount' => 'amount'],
    'accounting.money.reverse' => ['label' => 'Reverse money put in, taken out or moved'],
    'accounting.currencies.store' => ['label' => 'Write an exchange rate by hand'],
    'accounting.expenses.store' => ['label' => 'Record an expense', 'amount' => 'amount'],
    'accounting.expenses.reverse' => ['label' => 'Reverse an expense'],
    'accounting.bills.pay' => ['label' => 'Pay a supplier', 'amount' => 'amount'],
    'accounting.branch_cash.store' => ['label' => 'Send cash to another branch', 'amount' => 'amount'],
    'accounting.years.close' => ['label' => 'Close the books of a year'],
    'accounting.years.reopen' => ['label' => 'Open a closed year again'],
    'accounting.journals.post' => ['label' => 'Post a journal written by hand'],
    'accounting.journals.void' => ['label' => 'Cancel a journal'],
    'payroll.approve_all' => ['label' => 'Approve the salaries of a month'],
    'payroll.salary.approve' => ['label' => 'Approve one salary'],
];
