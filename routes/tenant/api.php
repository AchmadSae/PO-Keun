<?php

/*
|--------------------------------------------------------------------------
| Tenant API Routes (/api/*)
|--------------------------------------------------------------------------
|
| Loaded by routes/tenant.php with the "api" group and tenant identification
| by domain. Routes are owned by their module (ADR-0001):
|   - Payment: payment gateway webhooks
|   - Fnb:     public QR ordering
|
*/

require app_path('Domain/Core/Payment/api.php');
require app_path('Domain/Fnb/api.php');
