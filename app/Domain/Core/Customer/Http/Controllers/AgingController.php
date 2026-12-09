<?php

namespace App\Domain\Core\Customer\Http\Controllers;

use App\Http\Controllers\Controller;
use Inertia\Inertia;

class AgingController extends Controller
{
    public function index()
    {
        return Inertia::render('Dashboard/Aging/Index');
    }
}
