<?php

/*
|--------------------------------------------------------------------------
| Papers that are signed in the system, step by step
|--------------------------------------------------------------------------
| An institution chooses which of these it signs and which role signs each
| step (see App\Services\Signings). Nobody signs two steps of one paper.
|
| steps  what each signature stands for, with the role proposed for it.
| last   an ability of one more person, who may be none of those who signed.
| for    'lenders' or 'insurers', when only that kind of institution has it.
*/

return [
    'loan' => [
        'label' => 'Loans', 'about' => 'Every loan is signed three times before it is approved. Whoever pays it out is none of the three.', 'for' => 'lenders',
        'steps' => [['Prepared by', 'loan_officer'], ['Checked by', 'accountant'], ['Approved by', 'director']], 'last' => 'loans.disburse',
    ],
    'payroll' => [
        'label' => 'Salaries of a month', 'about' => 'Salaries are posted to the books when both have signed. Payslips carry the signature.',
        'steps' => [['Prepared by', 'accountant'], ['Approved by', 'director']],
    ],
    'bot' => [
        'label' => 'Returns to the Bank of Tanzania', 'about' => 'A quarter is submitted with the second signature.', 'for' => 'lenders',
        'steps' => [['Prepared by', 'accountant'], ['Reviewed by', 'director']],
    ],
    // Who asks and who agrees follow from the work itself, so no roles are chosen.
    'approval' => [
        'label' => 'Work that needs a second person', 'about' => 'Whoever asks signs, and whoever agrees signs. Each answer can be printed as a paper.',
        'steps' => [['Asked by', null], ['Agreed by', null]],
    ],
];
