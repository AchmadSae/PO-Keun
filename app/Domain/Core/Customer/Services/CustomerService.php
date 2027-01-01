<?php

namespace App\Domain\Core\Customer\Services;

use App\Domain\Core\Customer\Models\Customer;
use App\Models\Region\City;
use App\Models\Region\District;
use App\Models\Region\Province;
use App\Models\Region\Village;
use Illuminate\Validation\ValidationException;

/** Customers and their membership, for the dashboard, the POS and /api/v1. */
class CustomerService
{
    public function __construct(private readonly LoyaltyService $loyalty) {}

    /** @param array<string, mixed> $data validated by CustomerRequest */
    public function create(array $data, bool $member): Customer
    {
        // refresh(): the loyalty counters have database defaults.
        return Customer::create([...$this->details($data), ...$this->membership(null, $member, $data['loyalty_tier'] ?? null)])->refresh();
    }

    /** @param array<string, mixed> $data validated by CustomerRequest */
    public function update(Customer $customer, array $data, bool $member): Customer
    {
        $customer->update([...$this->details($data), ...$this->membership($customer, $member, $data['loyalty_tier'] ?? null)]);

        return $customer;
    }

    /** A former member keeps the code, the tier and the points, and gets them back when activated again. */
    public function setMembership(Customer $customer, bool $member, ?string $tier = null): Customer
    {
        $customer->update($this->membership($customer, $member, $tier));

        return $customer;
    }

    public function delete(Customer $customer): void
    {
        // Sales of every outlet count, and the receivables are made by those sales.
        if ($customer->transactions()->withoutGlobalScope('outlet')->exists() || $customer->receivables()->withoutGlobalScope('outlet')->exists()) {
            throw ValidationException::withMessages(['customer' => 'Pelanggan memiliki riwayat transaksi, tidak dapat dihapus.']);
        }

        $customer->delete();
    }

    private function details(array $data): array
    {
        $province = $data['province_id'] ?? null;
        $regency = $data['regency_id'] ?? null;
        $district = $data['district_id'] ?? null;
        $village = $data['village_id'] ?? null;

        return [
            'name' => $data['name'],
            'no_telp' => $data['no_telp'],
            'address' => $data['address'],
            'province_id' => $province,
            'province_name' => $province ? Province::where('code', $province)->value('name') : null,
            'regency_id' => $regency,
            'regency_name' => $regency ? City::where('code', $regency)->value('name') : null,
            'district_id' => $district,
            'district_name' => $district ? District::where('code', $district)->value('name') : null,
            'village_id' => $village,
            'village_name' => $village ? Village::where('code', $village)->value('name') : null,
        ];
    }

    private function membership(?Customer $customer, bool $member, ?string $tier): array
    {
        $currentTier = $customer?->loyalty_tier ?? LoyaltyService::TIER_REGULAR;

        return [
            'is_loyalty_member' => $member,
            'member_code' => $customer?->member_code ?? ($member ? $this->loyalty->issueMemberCode() : null),
            'loyalty_tier' => $member ? ($tier ?? $currentTier) : $currentTier,
            'loyalty_member_since' => $customer?->loyalty_member_since ?? ($member ? now() : null),
        ];
    }
}
