<?php

namespace App\Domain\Core\Payment\Services;

use App\Domain\Core\Audit\Services\AuditLogService;
use App\Domain\Core\Payment\Models\PaymentSetting;
use Illuminate\Validation\ValidationException;

/**
 * Payment gateway settings of the dashboard page and /api/v1 (P7-06.7). The secrets (server key,
 * secret key, callback token) are written here and never read back to a client.
 */
class PaymentSettingService
{
    public function __construct(private readonly AuditLogService $auditLogService) {}

    public function setting(): PaymentSetting
    {
        return PaymentSetting::firstOrCreate([], ['default_gateway' => 'cash']);
    }

    /** What a client may see: no secret, and no part of one. */
    public function details(PaymentSetting $setting): array
    {
        return [
            'default_gateway' => $setting->default_gateway,
            'bank_transfer_enabled' => (bool) $setting->bank_transfer_enabled,
            'midtrans_enabled' => (bool) $setting->midtrans_enabled,
            'midtrans_client_key' => $setting->midtrans_client_key,
            'midtrans_production' => (bool) $setting->midtrans_production,
            'xendit_enabled' => (bool) $setting->xendit_enabled,
            'xendit_public_key' => $setting->xendit_public_key,
            'xendit_production' => (bool) $setting->xendit_production,
        ];
    }

    /** @return list<array{value: string, label: string}> */
    public function supportedGateways(): array
    {
        return [
            ['value' => 'cash', 'label' => 'Tunai'],
            ['value' => PaymentSetting::GATEWAY_BANK_TRANSFER, 'label' => 'Transfer Bank'],
            ['value' => PaymentSetting::GATEWAY_MIDTRANS, 'label' => 'Midtrans'],
            ['value' => PaymentSetting::GATEWAY_XENDIT, 'label' => 'Xendit'],
        ];
    }

    public function webhookUrls(): array
    {
        return ['midtrans' => route('webhooks.midtrans'), 'xendit' => route('webhooks.xendit')];
    }

    /** @return string[] */
    public function webhookWarnings(PaymentSetting $setting): array
    {
        $appUrl = (string) config('app.url');
        $warnings = [];

        if (blank($appUrl)) {
            $warnings[] = 'APP_URL belum diatur. Webhook URL yang dihasilkan bisa tidak valid untuk Midtrans/Xendit.';
        } elseif ($this->isLocalAppUrl($appUrl)) {
            $warnings[] = 'APP_URL masih mengarah ke localhost atau 127.0.0.1. Payment gateway membutuhkan URL publik yang bisa diakses dari internet.';
        }

        if ($setting->xendit_enabled && ! $setting->secretConfigured('xendit_callback_token')) {
            $warnings[] = 'Xendit aktif tetapi callback token belum diisi. Webhook Xendit akan ditolak sampai token tersedia.';
        }

        return $warnings;
    }

    /**
     * An empty or missing secret keeps the stored one.
     *
     * @param  array<string, mixed>  $data  validated by PaymentSettingRequest
     */
    public function update(array $data): PaymentSetting
    {
        $setting = $this->setting();
        $beforeState = $setting->replicate();
        $clientKey = array_key_exists('midtrans_client_key', $data) ? $data['midtrans_client_key'] : $setting->midtrans_client_key;
        $publicKey = array_key_exists('xendit_public_key', $data) ? $data['xendit_public_key'] : $setting->xendit_public_key;

        $midtransEnabled = (bool) ($data['midtrans_enabled'] ?? false);
        $xenditEnabled = (bool) ($data['xendit_enabled'] ?? false);
        $resolvedMidtransServerKey = $setting->secretManagedByEnvironment('midtrans_server_key')
            ? $setting->resolvedSecret('midtrans_server_key')
            : (($data['midtrans_server_key'] ?? null) ?: $setting->getAttributeValue('midtrans_server_key'));
        $resolvedXenditSecretKey = $setting->secretManagedByEnvironment('xendit_secret_key')
            ? $setting->resolvedSecret('xendit_secret_key')
            : (($data['xendit_secret_key'] ?? null) ?: $setting->getAttributeValue('xendit_secret_key'));
        $resolvedXenditCallbackToken = $setting->secretManagedByEnvironment('xendit_callback_token')
            ? $setting->resolvedSecret('xendit_callback_token')
            : (($data['xendit_callback_token'] ?? null) ?: $setting->getAttributeValue('xendit_callback_token'));

        if ($midtransEnabled && (blank($resolvedMidtransServerKey) || blank($clientKey))) {
            throw ValidationException::withMessages([
                'midtrans_server_key' => 'Server key dan Client key Midtrans wajib diisi saat mengaktifkan Midtrans.',
            ]);
        }

        if ($xenditEnabled && blank($resolvedXenditSecretKey)) {
            throw ValidationException::withMessages([
                'xendit_secret_key' => 'Secret key Xendit wajib diisi saat mengaktifkan Xendit.',
            ]);
        }

        if ($xenditEnabled && blank($resolvedXenditCallbackToken)) {
            throw ValidationException::withMessages([
                'xendit_callback_token' => 'Callback token Xendit wajib diisi saat mengaktifkan Xendit.',
            ]);
        }

        if (
            $data['default_gateway'] !== 'cash'
            && ! (($data['default_gateway'] === PaymentSetting::GATEWAY_BANK_TRANSFER && ($data['bank_transfer_enabled'] ?? false))
                || ($data['default_gateway'] === PaymentSetting::GATEWAY_MIDTRANS && $midtransEnabled)
                || ($data['default_gateway'] === PaymentSetting::GATEWAY_XENDIT && $xenditEnabled))
        ) {
            throw ValidationException::withMessages([
                'default_gateway' => 'Gateway default harus dalam kondisi aktif.',
            ]);
        }

        $setting->update([
            'default_gateway' => $data['default_gateway'],
            'bank_transfer_enabled' => (bool) ($data['bank_transfer_enabled'] ?? false),
            'midtrans_enabled' => $midtransEnabled,
            'midtrans_server_key' => $setting->secretManagedByEnvironment('midtrans_server_key')
                ? $setting->getAttributeValue('midtrans_server_key')
                : (($data['midtrans_server_key'] ?? null) ?: $setting->getAttributeValue('midtrans_server_key')),
            'midtrans_client_key' => $clientKey,
            'midtrans_production' => (bool) ($data['midtrans_production'] ?? false),
            'xendit_enabled' => $xenditEnabled,
            'xendit_secret_key' => $setting->secretManagedByEnvironment('xendit_secret_key')
                ? $setting->getAttributeValue('xendit_secret_key')
                : (($data['xendit_secret_key'] ?? null) ?: $setting->getAttributeValue('xendit_secret_key')),
            'xendit_public_key' => $publicKey,
            'xendit_callback_token' => $setting->secretManagedByEnvironment('xendit_callback_token')
                ? $setting->getAttributeValue('xendit_callback_token')
                : (($data['xendit_callback_token'] ?? null) ?: $setting->getAttributeValue('xendit_callback_token')),
            'xendit_production' => (bool) ($data['xendit_production'] ?? false),
        ]);

        $this->auditLogService->log(
            event: 'payment.setting.updated',
            module: 'payment_settings',
            auditable: $setting,
            description: 'Konfigurasi payment gateway diperbarui.',
            before: [
                'default_gateway' => $beforeState->default_gateway,
                'bank_transfer_enabled' => (bool) $beforeState->bank_transfer_enabled,
                'midtrans_enabled' => (bool) $beforeState->midtrans_enabled,
                'midtrans_production' => (bool) $beforeState->midtrans_production,
                'xendit_enabled' => (bool) $beforeState->xendit_enabled,
                'xendit_production' => (bool) $beforeState->xendit_production,
                'midtrans_server_key' => filled($beforeState->midtrans_server_key) ? 'configured' : 'empty',
                'midtrans_client_key' => filled($beforeState->midtrans_client_key) ? 'configured' : 'empty',
                'xendit_secret_key' => filled($beforeState->xendit_secret_key) ? 'configured' : 'empty',
                'xendit_public_key' => filled($beforeState->xendit_public_key) ? 'configured' : 'empty',
                'xendit_callback_token' => filled($beforeState->xendit_callback_token) ? 'configured' : 'empty',
            ],
            after: [
                'default_gateway' => $setting->default_gateway,
                'bank_transfer_enabled' => (bool) $setting->bank_transfer_enabled,
                'midtrans_enabled' => (bool) $setting->midtrans_enabled,
                'midtrans_production' => (bool) $setting->midtrans_production,
                'xendit_enabled' => (bool) $setting->xendit_enabled,
                'xendit_production' => (bool) $setting->xendit_production,
                'midtrans_server_key' => $this->auditLogService->credentialState($beforeState->midtrans_server_key, $setting->midtrans_server_key),
                'midtrans_client_key' => $this->auditLogService->credentialState($beforeState->midtrans_client_key, $setting->midtrans_client_key),
                'xendit_secret_key' => $this->auditLogService->credentialState($beforeState->xendit_secret_key, $setting->xendit_secret_key),
                'xendit_public_key' => $this->auditLogService->credentialState($beforeState->xendit_public_key, $setting->xendit_public_key),
                'xendit_callback_token' => $this->auditLogService->credentialState($beforeState->xendit_callback_token, $setting->xendit_callback_token),
            ],
        );

        $this->logEnvironmentOverride($setting, 'Perubahan payment settings tetap tunduk pada env override untuk secret sensitif.');

        return $setting;
    }

    public function logEnvironmentOverride(PaymentSetting $setting, string $description): void
    {
        $sources = collect($setting->paymentSettingSources())->filter(fn (array $source) => $source['source'] === 'env')->keys();

        if ($sources->isEmpty()) {
            return;
        }

        $this->auditLogService->log(
            event: 'security.payment_secret_source_overridden',
            module: 'security',
            auditable: $setting,
            description: $description,
            meta: ['severity' => 'info', 'sources' => $sources->all()],
        );
    }

    private function isLocalAppUrl(string $appUrl): bool
    {
        $host = parse_url($appUrl, PHP_URL_HOST);

        return in_array($host, ['localhost', '127.0.0.1'], true)
            || str_ends_with((string) $host, '.test');
    }
}
