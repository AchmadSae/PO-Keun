<?php

namespace App\Domain\Platform\Http\Controllers;

use App\Domain\Platform\Billing\BillingNotification;
use App\Domain\Platform\Billing\BillingWebhookParser;
use App\Domain\Platform\Billing\BillingWebhookProcessor;
use App\Domain\Platform\Billing\InvalidBillingWebhook;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Platform billing notifications from the payment provider (P6-02), central domain only.
 *
 * Answers 200 for every verified notification, including unknown invoices and amount mismatches
 * (those are stored and reported by subscriptions:reconcile): a non-2xx would only make the provider
 * retry the same notification forever. Bad signature is 403 and nothing is stored.
 */
class BillingWebhookController extends Controller
{
    public function __construct(
        private readonly BillingWebhookParser $parser,
        private readonly BillingWebhookProcessor $processor,
    ) {}

    public function midtrans(Request $request): JsonResponse
    {
        return $this->handle('midtrans', $request, fn () => $this->parser->midtrans($request));
    }

    public function xendit(Request $request): JsonResponse
    {
        return $this->handle('xendit', $request, fn () => $this->parser->xendit($request));
    }

    /** @param  callable(): BillingNotification  $parse */
    private function handle(string $provider, Request $request, callable $parse): JsonResponse
    {
        try {
            $notification = $parse();
        } catch (InvalidBillingWebhook $e) {
            Log::warning('Billing webhook rejected', [
                'provider' => $provider,
                'verification_result' => $e->category === 'invalid_signature' ? 'invalid' : 'rejected',
                'error_category' => $e->category,
            ]);

            return response()->json(['status' => 'error', 'message' => $e->getMessage()], $e->httpStatus);
        }

        ['event' => $event, 'duplicate' => $duplicate] = $this->processor->process($notification);

        return response()->json(['status' => 'success', 'outcome' => $event->outcome, 'duplicate' => $duplicate]);
    }
}
