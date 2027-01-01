<?php

namespace Tests\Feature\Api\V1;

use App\Domain\Core\Customer\Models\Customer;
use App\Domain\Core\Customer\Models\Receivable;
use App\Domain\Core\Customer\Models\ReceivablePayment;
use App\Domain\Core\Outlet\Http\Middleware\ResolveCurrentOutlet;
use App\Domain\Core\Outlet\Models\Outlet;
use App\Domain\Core\Sales\Models\Transaction;
use App\Models\User;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/** P7-06.6 (#149): receivables, their payments and their aging over /api/v1. */
class ReceivableApiTest extends TestCase
{
    private const PERMISSIONS = ['dashboard-access', 'receivables-access', 'receivables-pay', 'crm-campaigns-create'];

    private User $user;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (self::PERMISSIONS as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        $this->user = User::factory()->create()->givePermissionTo(self::PERMISSIONS);
        $this->actingAs($this->user);
        $this->customer = Customer::create(['name' => 'Budi', 'no_telp' => '6281200001', 'address' => 'Jl. Uji 1']);
    }

    public function test_a_receivable_is_paid_in_parts_and_never_more_than_the_rest(): void
    {
        $sale = Transaction::create([
            'customer_id' => $this->customer->id, 'cashier_id' => $this->user->id, 'invoice' => 'TRX-1', 'cash' => 0, 'change' => 0,
            'discount' => 0, 'grand_total' => 10000, 'payment_method' => 'pay_later', 'payment_status' => 'unpaid',
        ]);
        $receivable = $this->receivable(10000, 10, ['transaction_id' => $sale->id]);

        $this->pay($receivable, 4000)->assertCreated()->assertJsonPath('data.status', 'partial')->assertJsonPath('data.remaining', 6000)->assertJsonCount(1, 'data.payments');
        $this->assertSame('unpaid', $sale->refresh()->payment_status);

        // The same payment sent twice: the second does not fit any more.
        $this->pay($receivable, 6000)->assertCreated()->assertJsonPath('data.status', 'paid');
        $this->pay($receivable, 6000)->assertStatus(422)->assertJsonPath('code', 'validation_failed')->assertJsonStructure(['errors' => ['amount']]);
        $this->from('/dashboard')->post("/dashboard/receivables/{$receivable->id}/pay", ['amount' => 1, 'paid_at' => now()->toDateString(), 'method' => 'cash'])
            ->assertRedirect('/dashboard')->assertSessionHas('error');

        $this->assertSame('paid', $sale->refresh()->payment_status);
        $this->assertEquals([10000, 2], [$receivable->refresh()->paid, ReceivablePayment::count()]);
    }

    /** Every late receivable was counted as 0-30 days late, here and on the dashboard. */
    public function test_receivables_are_aged_and_filtered_by_the_status_shown(): void
    {
        foreach ([-10 => 1000, -45 => 2000, -75 => 3000, -120 => 4000, 10 => 5000] as $days => $total) {
            $this->receivable($total, $days);
        }

        $expected = ['current' => 5000, '0-30' => 1000, '31-60' => 2000, '61-90' => 3000, '90+' => 4000];
        foreach (['/api/v1/receivables/aging' => 'data.aging_summary', '/dashboard/receivables/aging' => 'aging_summary'] as $url => $path) {
            $this->assertEquals($expected, collect($this->getJson($url)->assertOk()->json($path))->pluck('remaining', 'bucket')->all());
        }

        $this->getJson('/api/v1/receivables?status=overdue')->assertOk()->assertJsonPath('meta.total', 4)->assertJsonPath('data.0.status', 'overdue');
        $this->getJson('/api/v1/receivables?status=unpaid')->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson("/api/v1/receivables/customer-statement?customer_id={$this->customer->id}")->assertOk()
            ->assertJsonPath('data.total_outstanding', 15000)->assertJsonCount(5, 'data.receivables')->assertJsonPath('data.customer.no_telp', '6281200001');
    }

    public function test_notes_sharing_and_the_document(): void
    {
        $receivable = $this->receivable(10000, 10);

        $this->patchJson("/api/v1/receivables/{$receivable->id}/collection-notes", ['collection_notes' => 'Dihubungi'])->assertOk()->assertJsonPath('data.collection_notes', 'Dihubungi');
        $this->postJson("/api/v1/receivables/{$receivable->id}/share-campaign")->assertCreated()->assertJsonPath('data.type', 'invoice_share')->assertJsonPath('data.logs_count', 1);
        $this->getJson('/api/v1/receivables/bank-accounts')->assertOk();
        $this->get("/api/v1/documents/receivables/{$receivable->id}")->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_receivables_of_another_outlet_are_not_found(): void
    {
        $receivable = $this->receivable(10000, 10);
        $branch = Outlet::create(['code' => 'CABANG', 'name' => 'Cabang']);
        foreach ([Outlet::default(), $branch] as $outlet) {
            $outlet->users()->attach($this->user->id);
        }
        $this->withSession([ResolveCurrentOutlet::SESSION_KEY => $branch->id]);

        $this->pay($receivable, 1000)->assertNotFound()->assertJsonPath('code', 'not_found');
        foreach ([['GET', "receivables/{$receivable->id}"], ['PATCH', "receivables/{$receivable->id}/collection-notes"], ['POST', "receivables/{$receivable->id}/share-campaign"], ['GET', "documents/receivables/{$receivable->id}"]] as [$method, $path]) {
            $this->json($method, "/api/v1/{$path}")->assertNotFound();
        }
        $this->getJson('/api/v1/receivables')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v1/receivables/aging')->assertOk()->assertJsonPath('data.collection_rate.total_count', 0)->assertJsonCount(0, 'data.top_customers');
        $this->getJson("/api/v1/receivables/customer-statement?customer_id={$this->customer->id}")->assertOk()->assertJsonPath('data.total_outstanding', 0);
        $this->assertEquals(0, Receivable::withoutOutletScope()->findOrFail($receivable->id)->paid);
    }

    public function test_every_action_needs_its_permission(): void
    {
        $receivable = $this->receivable(10000, 10);
        $this->actingAs(User::factory()->create());

        $this->pay($receivable, 1)->assertForbidden()->assertJsonPath('code', 'forbidden');
        foreach (['receivables', 'receivables/aging', "receivables/{$receivable->id}", "documents/receivables/{$receivable->id}", 'receivables/bank-accounts', 'receivables/customer-statement'] as $path) {
            $this->getJson("/api/v1/{$path}")->assertForbidden();
        }
    }

    private function pay(Receivable $receivable, int $amount)
    {
        return $this->postJson("/api/v1/receivables/{$receivable->id}/pay", ['amount' => $amount, 'paid_at' => now()->toDateString(), 'method' => 'cash']);
    }

    private function receivable(int $total, int $dueInDays, array $extra = []): Receivable
    {
        return Receivable::create([
            'customer_id' => $this->customer->id, 'invoice' => "INV-{$total}", 'total' => $total, 'paid' => 0,
            'due_date' => now()->addDays($dueInDays)->toDateString(), 'status' => 'unpaid', ...$extra,
        ]);
    }
}
