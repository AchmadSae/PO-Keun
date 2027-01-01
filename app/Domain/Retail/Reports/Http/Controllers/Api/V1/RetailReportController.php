<?php

namespace App\Domain\Retail\Reports\Http\Controllers\Api\V1;

use App\Domain\Core\Sales\Http\Requests\ReportRequest;
use App\Domain\Retail\Reports\Services\RetailReportService;
use App\Http\Controllers\Controller;
use App\Support\Api\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;

class RetailReportController extends Controller
{
    public function __construct(private readonly RetailReportService $report) {}

    /** Ringkasan laporan retail dan perbandingan outlet */
    public function show(ReportRequest $request): JsonResponse
    {
        return response()->json(['data' => [
            'summary' => $this->report->summary($request->filters()),
            'outlet_comparison' => $this->report->outletComparison($request->filters()),
        ]]);
    }

    /** Penjualan, margin, dan retur per SKU atau varian */
    public function items(ReportRequest $request): AnonymousResourceCollection
    {
        return JsonResource::collection($this->report->items($request->filters(), Pagination::perPage($request)));
    }
}
