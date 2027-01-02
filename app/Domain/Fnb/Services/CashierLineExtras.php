<?php

namespace App\Domain\Fnb\Services;

use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Fnb\Models\FnbCartLine;
use App\Domain\Fnb\Models\FnbTransactionDetailNote;
use App\Domain\Fnb\Models\Modifier;
use App\Domain\Fnb\Models\TransactionDetailModifier;
use App\Domain\Shared\Capabilities\CapabilityChecker;
use App\Domain\Shared\Sales\LineExtras;
use App\Support\Api\ApiException;
use Illuminate\Validation\ValidationException;

/** Modifiers and notes on the cashier's lines (P7-07.2), with the same rules as a QR order. */
class CashierLineExtras implements LineExtras
{
    private const CAPABILITY = 'fnb.modifier.manage';

    public function __construct(
        private readonly ModifierGroupService $modifierGroups,
        private readonly CapabilityChecker $capabilities
    ) {}

    public function choices(array $productIds): array
    {
        return $this->capabilities->allows(self::CAPABILITY) ? $this->modifierGroups->choicesFor($productIds) : [];
    }

    public function select(int $productId, array $modifierIds, ?string $note, bool $requireMinimum): array
    {
        $note = trim((string) $note) ?: null;

        if (! $this->capabilities->allows(self::CAPABILITY)) {
            if ($modifierIds !== [] || $note !== null) {
                throw new ApiException(403, 'capability_unavailable', 'Modifier dan catatan item tidak tersedia untuk profil usaha ini.');
            }

            return ['modifiers' => [], 'note' => null];
        }

        try {
            $modifiers = $this->modifierGroups->validateSelection(Product::findOrFail($productId), $modifierIds, $requireMinimum);
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(['modifier_ids' => $exception->getMessage()]);
        }

        return [
            'modifiers' => $modifiers->sortBy('id')->map(fn (Modifier $modifier) => [
                'id' => $modifier->id,
                'group_name' => $modifier->modifierGroup->name,
                'name' => $modifier->name,
                'price_delta' => $modifier->price_delta,
            ])->values()->all(),
            'note' => $note,
        ];
    }

    public function matching(array $cartIds, array $selection): ?int
    {
        $lines = FnbCartLine::query()->whereIn('cart_id', $cartIds)->get()->keyBy('cart_id');
        $wanted = [array_column($selection['modifiers'], 'id'), $selection['note']];

        foreach ($cartIds as $cartId) {
            $line = $lines->get($cartId);

            if ([array_column($line?->modifiers ?? [], 'id'), $line?->note] === $wanted) {
                return $cartId;
            }
        }

        return null;
    }

    public function attach(int $cartId, array $selection): void
    {
        if ($selection['modifiers'] !== [] || $selection['note'] !== null) {
            FnbCartLine::create(['cart_id' => $cartId, ...$selection]);
        }
    }

    public function forCartLines(array $quantities): array
    {
        $lines = FnbCartLine::query()->whereIn('cart_id', array_keys($quantities))->get()->keyBy('cart_id');
        $current = Modifier::query()
            ->with('modifierGroup')
            ->whereIn('id', $lines->flatMap(fn (FnbCartLine $line) => array_column($line->modifiers, 'id'))->unique())
            ->get()
            ->keyBy('id');

        $extras = [];
        foreach ($quantities as $cartId => $qty) {
            $line = $lines->get($cartId);
            $modifiers = array_map(function (array $chosen) use ($current) {
                $modifier = $current->get($chosen['id']);

                return [
                    'id' => (int) $chosen['id'],
                    'group_name' => $modifier?->modifierGroup->name ?? $chosen['group_name'],
                    'name' => $modifier->name ?? $chosen['name'],
                    'price_delta' => (int) ($modifier->price_delta ?? $chosen['price_delta']),
                    'available' => (bool) $modifier?->is_active,
                ];
            }, $line->modifiers ?? []);

            $extras[$cartId] = $this->extras($modifiers, $qty, $line?->note);
        }

        return $extras;
    }

    public function ensureSellable(int $cartId, int $productId, string $title, bool $requireMinimum): void
    {
        $line = FnbCartLine::query()->where('cart_id', $cartId)->first();

        try {
            $this->select($productId, array_column($line->modifiers ?? [], 'id'), $line?->note, $requireMinimum);
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(['items' => "{$title}: {$exception->getMessage()}"]);
        }
    }

    public function record(int $transactionDetailId, int $qty, array $extras): void
    {
        // The group is only kept for traceability; the names and price are the snapshot (ADR-0005).
        $groupIds = Modifier::query()->whereIn('id', array_column($extras['modifiers'], 'id'))->pluck('modifier_group_id', 'id');

        foreach ($extras['modifiers'] as $modifier) {
            TransactionDetailModifier::create([
                'transaction_detail_id' => $transactionDetailId,
                'modifier_group_id' => $groupIds->get($modifier['id']),
                'modifier_id' => $groupIds->has($modifier['id']) ? $modifier['id'] : null,
                'group_name' => $modifier['group_name'],
                'modifier_name' => $modifier['name'],
                'price_delta' => $modifier['price_delta'],
                'qty' => $qty,
            ]);
        }

        if ($extras['note'] !== null) {
            FnbTransactionDetailNote::create(['transaction_detail_id' => $transactionDetailId, 'note' => $extras['note']]);
        }
    }

    public function forSoldLines(array $transactionDetailIds): array
    {
        $modifiers = TransactionDetailModifier::query()->whereIn('transaction_detail_id', $transactionDetailIds)->orderBy('id')->get()->groupBy('transaction_detail_id');
        $notes = FnbTransactionDetailNote::query()->whereIn('transaction_detail_id', $transactionDetailIds)->pluck('note', 'transaction_detail_id');

        $extras = [];
        foreach ($transactionDetailIds as $detailId) {
            $sold = $modifiers->get($detailId, collect());
            $extras[$detailId] = $this->extras($sold->map(fn (TransactionDetailModifier $modifier) => [
                'id' => $modifier->modifier_id,
                'group_name' => $modifier->group_name,
                'name' => $modifier->modifier_name,
                'price_delta' => $modifier->price_delta,
                'available' => true,
            ])->all(), (int) ($sold->first()->qty ?? 0), $notes->get($detailId));
        }

        return $extras;
    }

    private function extras(array $modifiers, int $qty, ?string $note): array
    {
        return [
            'modifiers' => $modifiers,
            'modifier_total' => (int) array_sum(array_column($modifiers, 'price_delta')) * $qty,
            'note' => $note,
        ];
    }
}
