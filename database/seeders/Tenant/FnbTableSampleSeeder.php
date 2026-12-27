<?php

namespace Database\Seeders\Tenant;

use App\Domain\Core\Outlet\Models\Outlet;
use App\Domain\Fnb\Models\Table;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/** Demo tables for the F&B sample tenant (P6-11), so the QR order flow can be tried. */
class FnbTableSampleSeeder extends Seeder
{
    private const TABLES = [
        ['Meja 1', 2, 'Indoor'],
        ['Meja 2', 4, 'Indoor'],
        ['Meja 3', 4, 'Teras'],
        ['Meja 4', 6, 'Teras'],
    ];

    public function run(): void
    {
        $outletId = Outlet::default()?->id;

        foreach (self::TABLES as [$name, $capacity, $location]) {
            Table::withoutOutletScope()->firstOrCreate(
                ['outlet_id' => $outletId, 'name' => $name],
                [
                    'slug' => Str::slug($name),
                    'capacity' => $capacity,
                    'location' => $location,
                    'qr_uuid' => (string) Str::uuid(),
                    'status' => Table::STATUS_AVAILABLE,
                ]
            );
        }
    }
}
