<?php

namespace App\Http\Controllers;

use App\Domain\Shared\Outlet\CurrentOutlet;
use App\Support\Bootstrap\Notifications;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    /**
     * Mark a single low-stock notification as read for the current user.
     */
    public function markLowStockRead(Request $request, Notifications $notifications)
    {
        $request->validate([
            'product_id' => ['required', 'exists:products,id'],
        ]);

        $notifications->markLowStockRead($request->user()->id, (int) $request->product_id);

        return back()->with('status', 'notification-read');
    }

    /**
     * Mark all low-stock notifications as read for the current user.
     */
    public function markAllLowStockRead(Request $request, Notifications $notifications)
    {
        $notifications->markAllLowStockRead($request->user()->id, app(CurrentOutlet::class)->id());

        return back()->with('status', 'notification-read-all');
    }
}
