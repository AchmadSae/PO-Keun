<?php

namespace App\Domain\Retail\Reports\Http\Controllers;

use App\Domain\Core\Catalog\Models\Category;
use App\Domain\Core\Sales\Services\ReportScope;
use App\Domain\Retail\Reports\Services\RetailReportService;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class RetailReportController extends Controller
{
    public function index(Request $request, ReportScope $scope, RetailReportService $report): Response
    {
        $filters = [
            ...$request->only(['start_date', 'end_date', 'category_id', 'search']),
            ...$scope->filters($request),
        ] + array_fill_keys(['start_date', 'end_date', 'category_id', 'search'], null);

        return Inertia::render('Dashboard/Reports/Retail', [
            'filters' => $filters,
            'categories' => Category::select('id', 'name')->orderBy('name')->get(),
            'reportScope' => $scope->options($request),
            'summary' => $report->summary($filters),
            'skuRows' => $report->items($filters),
            'outletComparison' => $report->outletComparison($filters),
        ]);
    }
}
