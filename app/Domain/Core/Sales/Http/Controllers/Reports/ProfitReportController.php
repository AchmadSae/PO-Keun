<?php

namespace App\Domain\Core\Sales\Http\Controllers\Reports;

use App\Domain\Core\Sales\Services\ReportScope;
use App\Domain\Core\Sales\Services\SalesReportService;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ProfitReportController extends Controller
{
    public function index(Request $request, ReportScope $scope, SalesReportService $report)
    {
        $filters = [
            'start_date' => $request->input('start_date'),
            'end_date' => $request->input('end_date'),
            'invoice' => $request->input('invoice'),
            'cashier_id' => $request->input('cashier_id'),
            'customer_id' => $request->input('customer_id'),
            ...$scope->filters($request),
        ];

        return Inertia::render('Dashboard/Reports/Profit', [
            'transactions' => $report->transactions($filters)->paginate(10)->withQueryString(),
            'summary' => $report->profitSummary($filters),
            'filters' => $filters,
            'cashiers' => $report->cashiers(),
            'customers' => $report->customers(),
            'reportScope' => $scope->options($request),
        ]);
    }
}
