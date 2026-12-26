<?php

namespace App\Domain\Platform\Console;

use App\Domain\Platform\Ops\OpsHealth;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Production health check (P6-04). Exit code 1 when a check fails, so an external monitor can poll it.
 * Failures are always logged as an error; with OPS_ALERT_EMAIL they are also e-mailed, once per
 * distinct set of failing checks per day, so an hourly run does not repeat the same mail.
 */
class OpsCheck extends Command
{
    protected $signature = 'ops:check';

    protected $description = 'Check backups, scheduler and failed jobs; alert when something needs action';

    public function handle(OpsHealth $health): int
    {
        $checks = $health->checks();

        $this->table(['Check', 'Status', 'Detail'], array_map(fn (array $c) => [$c['key'], $c['status'], $c['message']], $checks));

        $failing = array_values(array_filter($checks, fn (array $c) => $c['status'] === 'fail'));

        if ($failing === []) {
            return self::SUCCESS;
        }

        $body = collect($failing)->map(fn (array $c) => "- {$c['key']}: {$c['message']}")->implode("\n");
        Log::error('ops.alert', ['checks' => array_column($failing, 'key'), 'detail' => $body]);

        $this->notify($body, array_column($failing, 'key'));

        return self::FAILURE;
    }

    private function notify(string $body, array $keys): void
    {
        $to = config('backup.alert_email');

        if (blank($to)) {
            return;
        }

        sort($keys);

        if (! Cache::add('ops.alert.'.sha1(implode(',', $keys)), true, now()->addDay())) {
            return;
        }

        try {
            Mail::raw("PO-keun membutuhkan tindakan:\n\n{$body}", fn ($message) => $message->to($to)->subject('[PO-keun] Alert operasional'));
        } catch (Throwable $e) {
            Log::error('ops.alert mail failed', ['error' => class_basename($e)]);
        }
    }
}
