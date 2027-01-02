<?php

namespace App\Domain\Core\Settings\Http\Controllers\Api\V1;

use App\Domain\Core\Settings\Http\Requests\LoyaltySettingsRequest;
use App\Domain\Core\Settings\Http\Requests\SalesTargetRequest;
use App\Domain\Core\Settings\Http\Requests\StoreProfileRequest;
use App\Domain\Core\Settings\Services\SettingsService;
use App\Http\Controllers\Controller;
use App\Support\TenantStorage;
use Illuminate\Http\JsonResponse;

class SettingController extends Controller
{
    public function __construct(private readonly SettingsService $settings) {}

    /** Profil toko */
    public function storeProfile(): JsonResponse
    {
        return response()->json(['data' => [
            ...$this->settings->storeProfile(),
            'store_logo_url' => TenantStorage::url($this->settings->logoPath()),
        ]]);
    }

    /** Ubah profil toko */
    public function updateStoreProfile(StoreProfileRequest $request): JsonResponse
    {
        $this->settings->updateStoreProfile($request->validated(), $request->file('store_logo'));

        return $this->storeProfile();
    }

    /** Target penjualan bulanan */
    public function target(): JsonResponse
    {
        return response()->json(['data' => ['monthly_sales_target' => (int) $this->settings->salesTarget()]]);
    }

    /** Ubah target penjualan bulanan */
    public function updateTarget(SalesTargetRequest $request): JsonResponse
    {
        $this->settings->updateSalesTarget($request->validated('monthly_sales_target'));

        return $this->target();
    }

    /** Pengaturan loyalti */
    public function loyalty(): JsonResponse
    {
        return response()->json(['data' => $this->settings->loyalty()]);
    }

    /** Ubah pengaturan loyalti dan hitung ulang tier member */
    public function updateLoyalty(LoyaltySettingsRequest $request): JsonResponse
    {
        $this->settings->updateLoyalty($request->validated());

        return $this->loyalty();
    }
}
