<?php

namespace Tests\Feature\Fnb;

use App\Domain\Core\Sales\Models\Transaction;
use App\Domain\Fnb\Models\Table;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * ADR-0001 quality gate: an F&B QR order must work with plain products. It needs a table and a
 * session, but no cashier shift and no serial/batch/expiry data, and stock is committed later.
 */
class QrOrderCheckoutTest extends TestCase
{
    public function test_qr_order_checkout_needs_no_cashier_shift_or_serial_data(): void
    {
        $table = Table::create([
            'name' => 'Meja 1',
            'slug' => 'meja-1',
            'qr_uuid' => (string) Str::uuid(),
            'capacity' => 4,
            'location' => 'Indoor',
            'status' => 'available',
        ]);

        $open = $this->getJson(route('api.qr.open', ['qr_uuid' => $table->qr_uuid]))
            ->assertOk()
            ->assertJsonPath('success', true);

        $sessionUuid = $open->json('data.session.session_uuid');
        $this->assertNotEmpty($sessionUuid);

        $checkout = $this->postJson(route('api.qr.checkout', ['session' => $sessionUuid]), [
            'grand_total' => 8000,
            'payment_method' => 'cash',
        ]);

        $checkout->assertOk()->assertJsonPath('success', true);

        $transaction = Transaction::where('invoice', $checkout->json('data.invoice'))->firstOrFail();
        $this->assertSame('qr', $transaction->origin);
        $this->assertFalse((bool) $transaction->stock_committed, 'Stock is committed later by the queued job, not at QR checkout.');
        $this->assertNull($transaction->cashier_shift_id, 'QR orders are not tied to a cashier shift.');
    }
}
