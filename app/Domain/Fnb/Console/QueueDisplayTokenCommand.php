<?php

namespace App\Domain\Fnb\Console;

use App\Domain\Core\Outlet\Models\Outlet;
use App\Domain\Fnb\Models\FnbQueueDisplay;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * P4-04: prints an outlet's public queue-display URL, creating its opaque token on first
 * run (the same provisioning step as a table's QR code). Run inside the tenant's context,
 * e.g. `php artisan tenants:run <slug> -- "fnb:queue-display 1"`.
 */
class QueueDisplayTokenCommand extends Command
{
    protected $signature = 'fnb:queue-display {outlet : Outlet id}';

    protected $description = "Print an outlet's public queue-display URL, creating its token if it has none yet";

    public function handle(): int
    {
        $outlet = Outlet::find((int) $this->argument('outlet'));

        if (! $outlet) {
            $this->error('Outlet tidak ditemukan.');

            return self::FAILURE;
        }

        $display = FnbQueueDisplay::firstOrCreate(
            ['outlet_id' => $outlet->id],
            ['token' => Str::random(40)]
        );

        $this->line(route('fnb.queue.display', $display->token));

        return self::SUCCESS;
    }
}
