<?php

namespace App\Domain\Core\Settings\Http\Controllers;

use App\Domain\Core\Settings\Http\Requests\LoyaltySettingsRequest;
use App\Domain\Core\Settings\Http\Requests\SalesTargetRequest;
use App\Domain\Core\Settings\Http\Requests\StoreProfileRequest;
use App\Domain\Core\Settings\Services\SettingsService;
use App\Http\Controllers\Controller;
use Inertia\Inertia;

class SettingController extends Controller
{
    public function __construct(private readonly SettingsService $settings) {}

    public function target()
    {
        return Inertia::render('Dashboard/Settings/Target', [
            'settings' => ['monthly_sales_target' => $this->settings->salesTarget()],
        ]);
    }

    public function updateTarget(SalesTargetRequest $request)
    {
        $this->settings->updateSalesTarget($request->validated('monthly_sales_target'));

        return back()->with('success', 'Target berhasil disimpan');
    }

    public function storeProfile()
    {
        return Inertia::render('Dashboard/Settings/Store', [
            'settings' => [...$this->settings->storeProfile(), 'store_logo' => $this->settings->logoPath() ?? ''],
        ]);
    }

    public function updateStoreProfile(StoreProfileRequest $request)
    {
        $this->settings->updateStoreProfile($request->validated(), $request->file('store_logo'));

        return back()->with('success', 'Profil toko berhasil diperbarui');
    }

    public function loyalty()
    {
        return Inertia::render('Dashboard/Settings/Loyalty', [
            'settings' => $this->settings->loyalty(),
        ]);
    }

    public function updateLoyalty(LoyaltySettingsRequest $request)
    {
        $this->settings->updateLoyalty($request->validated());

        return back()->with('success', 'Pengaturan loyalty berhasil disimpan');
    }
}
