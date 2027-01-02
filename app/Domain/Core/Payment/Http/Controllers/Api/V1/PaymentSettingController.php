<?php

namespace App\Domain\Core\Payment\Http\Controllers\Api\V1;

use App\Domain\Core\Payment\Http\Requests\PaymentSettingRequest;
use App\Domain\Core\Payment\Models\PaymentSetting;
use App\Domain\Core\Payment\Services\PaymentSettingService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

class PaymentSettingController extends Controller
{
    public function __construct(private readonly PaymentSettingService $payments) {}

    /** Pengaturan pembayaran, tanpa rahasia gateway */
    public function show(): JsonResponse
    {
        $setting = $this->payments->setting();
        $this->payments->logEnvironmentOverride($setting, 'Konfigurasi payment memakai env override untuk secret sensitif.');

        return $this->details($setting);
    }

    /** Ubah pengaturan pembayaran */
    public function update(PaymentSettingRequest $request): JsonResponse
    {
        return $this->details($this->payments->update($request->validated()));
    }

    private function details(PaymentSetting $setting): JsonResponse
    {
        return response()->json(['data' => [
            ...$this->payments->details($setting),
            // Not even the masked value of the dashboard page, which shows the last characters.
            'secrets' => collect($setting->paymentSettingSources())
                ->map(fn (array $source) => collect($source)->only(['configured', 'managed_by_environment'])),
            'supported_gateways' => $this->payments->supportedGateways(),
            'webhook_urls' => $this->payments->webhookUrls(),
            'webhook_warnings' => $this->payments->webhookWarnings($setting),
        ]]);
    }
}
