<?php

return [
    // Free days a new institution gets.
    'trial_days' => 5,

    // A renewal invoice is issued this many days before the paid period ends.
    'invoice_days_before' => 7,

    // Days after the paid period ends before access is limited to billing.
    'grace_days' => 7,

    // Who is told by email when the system fails or a backup is missing.
    'alerts_to' => env('ALERTS_TO'),
];
