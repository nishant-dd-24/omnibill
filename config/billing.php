<?php

return [

    /*
    | Retries after a failed payment. The dunning command runs once a day.
    | When an invoice has had max_attempts failed payments, it is marked
    | uncollectible and its subscription ends. Until then, a new payment is
    | requested once retry_after_days have passed since the last failure.
    */
    'dunning' => [
        'max_attempts' => (int) env('BILLING_DUNNING_MAX_ATTEMPTS', 3),
        'retry_after_days' => (int) env('BILLING_DUNNING_RETRY_AFTER_DAYS', 3),
    ],

];
