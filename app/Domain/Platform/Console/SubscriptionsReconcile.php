<?php

namespace App\Domain\Platform\Console;

use App\Domain\Platform\Billing\BillingReconciler;
use Illuminate\Console\Command;

/**
 * Reports where subscription invoices and stored provider notifications disagree (P6-02).
 * Exit code 1 when there is at least one error finding, so a scheduler or CI job can alert on it.
 */
class SubscriptionsReconcile extends Command
{
    protected $signature = 'subscriptions:reconcile';

    protected $description = 'Report subscription invoices that disagree with the billing notifications received';

    public function handle(BillingReconciler $reconciler): int
    {
        $findings = $reconciler->findings();

        if ($findings->isEmpty()) {
            $this->info('Invoices and billing notifications agree.');

            return self::SUCCESS;
        }

        $this->table(['Severity', 'Type', 'Reference', 'Detail'], $findings->map(fn (array $f) => [$f['severity'], $f['type'], $f['reference'], $f['detail']])->all());

        $errors = $findings->where('severity', 'error')->count();
        $this->line("{$errors} error(s), ".($findings->count() - $errors).' info.');

        return $errors === 0 ? self::SUCCESS : self::FAILURE;
    }
}
