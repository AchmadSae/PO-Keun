<?php

namespace App\Domain\Core\Sales\Http\Controllers\Api\V1;

use App\Domain\Core\Sales\Http\Requests\ReportRequest;
use App\Domain\Core\Sales\Http\Resources\ReportTransactionResource;
use App\Domain\Core\Sales\Services\ReportScope;
use App\Domain\Core\Sales\Services\SalesInsightsService;
use App\Domain\Core\Sales\Services\SalesReportService;
use App\Http\Controllers\Controller;
use App\Support\Api\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Str;

class ReportController extends Controller
{
    public function __construct(private readonly SalesReportService $reports) {}

    /** Pilihan filter laporan */
    public function options(Request $request, ReportScope $scope): JsonResponse
    {
        return response()->json(['data' => [
            'cashiers' => $this->reports->cashiers()->map->only(['id', 'name']),
            'categories' => $this->reports->categories()->map->only(['id', 'name']),
            'can_see_all_outlets' => $scope->options($request)['can_see_all_outlets'],
            'business_profiles' => $scope->options($request)['profiles'],
        ]]);
    }

    /** Ringkasan laporan penjualan */
    public function sales(ReportRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->reports->salesSummary($request->filters())]);
    }

    /** Transaksi di laporan penjualan */
    public function salesTransactions(ReportRequest $request): AnonymousResourceCollection
    {
        return $this->transactions($request);
    }

    /** Ringkasan laporan laba */
    public function profits(ReportRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->reports->profitSummary($request->filters())]);
    }

    /** Transaksi di laporan laba */
    public function profitTransactions(ReportRequest $request): AnonymousResourceCollection
    {
        return $this->transactions($request);
    }

    /** Wawasan penjualan: jam ramai, produk, margin, kasir, stok, promo, loyalti, dan CRM */
    public function insights(ReportRequest $request, SalesInsightsService $insights): JsonResponse
    {
        return response()->json(['data' => collect($insights->report($request->filters()))->mapWithKeys(fn ($value, $key) => [Str::snake($key) => $value])]);
    }

    private function transactions(ReportRequest $request): AnonymousResourceCollection
    {
        return Pagination::collection($this->reports->transactions($request->filters()), $request, ReportTransactionResource::class);
    }
}
