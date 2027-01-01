<?php

namespace App\Domain\Core\Payment\Http\Controllers;

use App\Domain\Core\Payment\Http\Requests\PaymentSettingRequest;
use App\Domain\Core\Payment\Services\PaymentSettingService;
use App\Http\Controllers\Controller;
use Inertia\Inertia;

class PaymentSettingController extends Controller
{
    public function __construct(private readonly PaymentSettingService $payments) {}

    public function edit()
    {
        $setting = $this->payments->setting();
        $this->payments->logEnvironmentOverride($setting, 'Konfigurasi payment memakai env override untuk secret sensitif.');

        return Inertia::render('Dashboard/Settings/Payment', [
            'setting' => $this->payments->details($setting),
            'paymentSettingSources' => $setting->paymentSettingSources(),
            'supportedGateways' => $this->payments->supportedGateways(),
            'webhookUrls' => $this->payments->webhookUrls(),
            'webhookWarnings' => $this->payments->webhookWarnings($setting),
        ]);
    }

    public function update(PaymentSettingRequest $request)
    {
        $this->payments->update($request->validated());

        return redirect()
            ->route('settings.payments.edit')
            ->with('success', 'Konfigurasi payment gateway berhasil disimpan.');
    }
}
