<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();

// CRM jobs are tenant-scoped: run them inside every active tenant (ADR-0002).
Schedule::command('tenants:each crm:sync-segments')->dailyAt('01:00')->withoutOverlapping();
Schedule::command('tenants:each crm:generate-reminders')->dailyAt('01:15')->withoutOverlapping();

// Subscription lifecycle is central, not tenant-scoped (P6-01): bill, then past_due -> grace -> suspended.
Schedule::command('subscriptions:advance')->hourly()->withoutOverlapping();
