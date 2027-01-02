<?php

namespace App\Http\Controllers;

use App\Domain\Core\Sales\Services\ReportScope;
use App\Support\DashboardSummary;
use Illuminate\Http\Request;
use Inertia\Inertia;

class DashboardController extends Controller
{
    public function index(Request $request, DashboardSummary $summary, ReportScope $reportScope)
    {
        return Inertia::render('Dashboard/Index', $summary->figures($reportScope->filters($request)));
    }
}
