<?php

namespace Tests\Feature\Core;

use App\Domain\Core\Purchasing\Models\Payable;
use App\Domain\Core\Purchasing\Models\Supplier;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/** P6-17 (#124): with('success') and with('error') reach the next page as props.flash, once. */
class FlashMessageTest extends TestCase
{
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        foreach (['dashboard-access', 'suppliers-access'] as $permission) {
            $this->user->givePermissionTo(Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']));
        }
    }

    public function test_success_message_reaches_the_next_page_only_once(): void
    {
        $this->from(route('suppliers.index'))->actingAs($this->user)
            ->post(route('suppliers.store'), ['name' => 'Supplier Uji'])
            ->assertRedirect(route('suppliers.index'));

        $this->assertFlash('Supplier berhasil ditambahkan.', null);
        $this->assertFlash(null, null);
    }

    public function test_refusal_message_reaches_the_next_page(): void
    {
        $supplier = Supplier::create(['name' => 'Supplier Berhutang']);
        Payable::create(['supplier_id' => $supplier->id, 'document_number' => 'INV-UJI', 'total' => 1000, 'paid' => 0, 'status' => 'unpaid']);

        $this->from(route('suppliers.index'))->actingAs($this->user)
            ->delete(route('suppliers.destroy', $supplier))
            ->assertRedirect(route('suppliers.index'));

        $this->assertFlash(null, 'Supplier memiliki hutang, tidak dapat dihapus.');
    }

    /** Without this a partial reload would keep the old message in the page and could show it again. */
    public function test_a_partial_reload_also_carries_flash(): void
    {
        $page = $this->actingAs($this->user)->get(route('suppliers.index'));

        $this->withSession(['success' => 'Tersimpan.'])->get(route('suppliers.index'), [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => $page->inertiaPage()['version'],
            'X-Inertia-Partial-Component' => $page->inertiaPage()['component'],
            'X-Inertia-Partial-Data' => 'suppliers',
        ])->assertOk()->assertJsonPath('props.flash.success', 'Tersimpan.')->assertJsonMissingPath('props.auth');
    }

    private function assertFlash(?string $success, ?string $error): void
    {
        $this->get(route('suppliers.index'))->assertInertia(fn (Assert $page) => $page
            ->where('flash.success', $success)
            ->where('flash.error', $error));
    }
}
