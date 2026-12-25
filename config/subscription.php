<?php

/*
|--------------------------------------------------------------------------
| Subscription lifecycle (P6-01)
|--------------------------------------------------------------------------
|
| trialing -> past_due -> grace -> suspended, and back to active on payment.
| The clock of past_due and grace starts at the due date of the unpaid invoice.
| Access rules per status are not decided here (see CapabilityResolver, P6-03).
|
*/

return [
    // Days an invoice may stay unpaid before the subscription moves from past_due to grace.
    'past_due_days' => (int) env('SUBSCRIPTION_PAST_DUE_DAYS', 3),

    // Days spent in grace before the subscription is suspended.
    'grace_days' => (int) env('SUBSCRIPTION_GRACE_DAYS', 7),
];
