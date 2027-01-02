<?php

namespace App\Domain\Core\Settings\Services;

use App\Domain\Core\Audit\Services\AuditLogService;
use App\Domain\Core\Customer\Services\LoyaltyService;
use App\Domain\Core\Settings\Models\Setting;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/** Store profile, sales target and loyalty settings of the dashboard pages and /api/v1 (P7-06.7). */
class SettingsService
{
    /** Setting key => description. The logo is stored apart. */
    private const PROFILE = [
        'store_name' => 'Nama toko',
        'store_address' => 'Alamat toko',
        'store_phone' => 'Telepon toko',
        'store_email' => 'Email toko',
        'store_website' => 'Website toko',
        'store_city' => 'Kota/Kabupaten toko',
    ];

    public function __construct(
        private readonly AuditLogService $auditLogService,
        private readonly LoyaltyService $loyaltyService
    ) {}

    /** @return array<string, ?string> */
    public function storeProfile(): array
    {
        return array_map(fn (string $key) => Setting::get($key, ''), array_combine(array_keys(self::PROFILE), array_keys(self::PROFILE)));
    }

    public function logoPath(): ?string
    {
        return Setting::get('store_logo') ?: null;
    }

    /** @param array<string, ?string> $data validated by StoreProfileRequest */
    public function updateStoreProfile(array $data, ?UploadedFile $logo): void
    {
        $before = $this->storeProfile();

        foreach (self::PROFILE as $key => $description) {
            Setting::set($key, $data[$key] ?? null, $description);
        }

        if ($logo) {
            if ($old = $this->logoPath()) {
                Storage::disk('public')->delete($old);
            }
            Setting::set('store_logo', $logo->store('store', 'public'), 'Logo toko');
        }

        $this->auditLogService->log(
            event: 'store.setting.updated',
            module: 'store_settings',
            auditable: ['target_label' => 'Store Profile'],
            description: 'Profil toko diperbarui.',
            before: [...$before, 'store_logo_changed' => false],
            after: [...$this->storeProfile(), 'store_logo_changed' => $logo !== null],
        );
    }

    public function salesTarget(): mixed
    {
        return Setting::get('monthly_sales_target', 0);
    }

    public function updateSalesTarget(mixed $target): void
    {
        Setting::set('monthly_sales_target', $target, 'Target penjualan bulanan');
    }

    /**
     * @scramble-return array{enable_earn: bool, enable_redeem: bool, earn_rate_amount: int, redeem_point_value: int, tiers: list<array{key: string, label: string, minimum_total_spent: int}>}
     */
    public function loyalty(): array
    {
        return $this->loyaltyService->settingsPayload();
    }

    /** @param array<string, mixed> $data validated by LoyaltySettingsRequest */
    public function updateLoyalty(array $data): void
    {
        $before = $this->loyalty();
        $this->loyaltyService->updateSettings([...$data, 'tiers' => array_map('intval', $data['tiers'])]);
        $this->loyaltyService->syncAllMemberTiers();

        $this->auditLogService->log(
            event: 'loyalty.setting.updated',
            module: 'loyalty_settings',
            auditable: ['target_label' => 'Loyalty Settings'],
            description: 'Pengaturan loyalty diperbarui.',
            before: $before,
            after: $this->loyalty()
        );
    }
}
