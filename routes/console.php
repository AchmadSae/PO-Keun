<?php

use App\Domain\Platform\Ops\OpsHealth;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();

// CRM jobs are tenant-scoped: run them inside every active tenant (ADR-0002).
Schedule::command('tenants:each crm:sync-segments')->dailyAt('01:00')->withoutOverlapping();
Schedule::command('tenants:each crm:generate-reminders')->dailyAt('01:15')->withoutOverlapping();

// Subscription lifecycle is central, not tenant-scoped (P6-01): bill, then past_due -> grace -> suspended.
Schedule::command('subscriptions:advance')->hourly()->withoutOverlapping();

// P6-04: central backups (RPO 24 h, retention 30 days), then a health check every hour. The heartbeat lets
// ops:check notice when the scheduler itself has stopped.
Schedule::command('backups:run')->dailyAt('02:00')->withoutOverlapping(120);
Schedule::command('ops:check')->hourly()->withoutOverlapping();
Schedule::call(fn () => Cache::put(OpsHealth::HEARTBEAT_KEY, now()->timestamp, now()->addHours(2)))->everyMinute()->name('ops-heartbeat');
