<?php

namespace App\Domain\Core\Sales\Http\Controllers\Reports;

use App\Domain\Core\Sales\Services\ReportScope;
use App\Domain\Core\Sales\Services\SalesInsightsService;
use App\Domain\Core\Sales\Services\SalesReportService;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;

class AdvancedSalesInsightsController extends Controller
{
    public function index(Request $request, ReportScope $scope, SalesInsightsService $insights, SalesReportService $report)
    {
        $filters = [
            'start_date' => $request->input('start_date'),
            'end_date' => $request->input('end_date'),
            'cashier_id' => $request->input('cashier_id'),
            'customer_id' => $request->input('customer_id'),
            'category_id' => $request->input('category_id'),
            ...$scope->filters($request),
        ];

        return Inertia::render('Dashboard/Reports/Insights', [
            'filters' => $filters,
            'cashiers' => $report->cashiers(),
            'customers' => $report->customers(),
            'categories' => $report->categories(),
            'reportScope' => $scope->options($request),
            ...$insights->report($filters),
        ]);
    }
}
