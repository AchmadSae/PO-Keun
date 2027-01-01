<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Core\Sales\Services\ReportScope;
use App\Http\Controllers\Controller;
use App\Support\DashboardSummary;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class DashboardController extends Controller
{
    /** Ringkasan dashboard: penjualan, laba, target, produk, stok, pelanggan, dan shift aktif */
    public function __invoke(Request $request, DashboardSummary $summary, ReportScope $scope): JsonResponse
    {
        $request->validate([
            'outlet' => ['nullable', 'in:all'],
            'business_profile' => ['nullable', 'string', 'max:50'],
        ]);

        return response()->json(['data' => collect($summary->figures($scope->filters($request)))->mapWithKeys(fn ($value, $key) => [Str::snake($key) => $value])]);
    }
}
