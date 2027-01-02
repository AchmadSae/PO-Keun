<?php

namespace App\Providers;

use App\Support\ApiDocs\Inference\PaginationExtension;
use App\Support\ApiDocs\Inference\ResolveExtension;
use App\Support\ApiDocs\Inference\RowCollectionToSchema;
use App\Support\ApiDocs\OpenApiRenderer;
use Dedoc\Scramble\Http\Middleware\RestrictedDocsAccess;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\Operation;
use Dedoc\Scramble\Support\Generator\Parameter;
use Dedoc\Scramble\Support\Generator\RequestBodyObject;
use Dedoc\Scramble\Support\Generator\Schema;
use Dedoc\Scramble\Support\Generator\Types\ObjectType;
use Dedoc\Scramble\Support\Generator\Types\StringType;
use Dedoc\Scramble\Support\RouteInfo;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * OpenAPI (Swagger-style) documentation: UI at /docs/api, document at /docs/api.json (P6-12).
 *
 * Both serve the committed docs/api/openapi.json with every endpoint, written by `php artisan docs:api`
 * (App\Support\ApiDocs\OpenApiRenderer) and kept in sync by its --check test. Scramble only infers the
 * schemas of the `/api/*` operations in it; payloads read with `$request->input()` (payment webhooks)
 * cannot be inferred, so they are described here.
 */
class ApiDocsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        Scramble::ignoreDefaultRoutes();
        Scramble::registerExtensions([PaginationExtension::class, ResolveExtension::class, RowCollectionToSchema::class]);
    }

    public function boot(): void
    {
        $this->routes();

        // Docs are available in local/staging only unless a deployment opts in (see docs/api.md).
        Gate::define('viewApiDocs', fn ($user = null) => app()->environment(['local', 'staging', 'testing'])
            || (bool) config('app.api_docs_public', false));

        Scramble::configure()
            ->withOperationTransformers(function (Operation $operation, RouteInfo $routeInfo) {
                match ($routeInfo->route->getName()) {
                    'webhooks.midtrans' => $this->midtrans($operation),
                    'webhooks.xendit' => $this->xendit($operation),
                    'api.qr.open' => $operation
                        ->summary('Open a table session by QR code')
                        ->description('Creates or resumes the active session of the table identified by the QR UUID and returns table, session and the checkout URL. Public, no authentication.')
                        ->setTags(['F&B QR ordering']),
                    'api.qr.checkout' => $operation
                        ->summary('Checkout a QR order')
                        ->description('Creates a draft QR transaction (`origin=qr`, no cashier shift) for an open table session and returns the invoice, the server-computed `grand_total` and the payment URL. Prices come from the catalog (sell price plus active standard/qty-break pricing rules); the client sends only `items` (product id + quantity) and cannot set any price or total. Stock is committed only after the payment webhook marks the transaction paid. 404 for an unknown session, 422 for a closed session or invalid items.')
                        ->setTags(['F&B QR ordering']),
                    default => null,
                };
            });
    }

    /** No `web` group: a session started here would replace the session cookie of the app on the same host. */
    private function routes(): void
    {
        Route::middleware(RestrictedDocsAccess::class)->group(function () {
            Route::view('docs/api', 'docs.api')->name('scramble.docs.ui');
            Route::get('docs/api.json', fn () => response()->file(base_path(OpenApiRenderer::FILE), ['Content-Type' => 'application/json']))
                ->name('scramble.docs.document');
        });
    }

    private function midtrans(Operation $operation): void
    {
        $operation->summary('Midtrans payment notification')
            ->description('Called by Midtrans. The `signature_key` is verified as `sha512(order_id + status_code + gross_amount + server_key)` using the tenant\'s own PaymentSetting. `order_id` is the transaction invoice number. 403 on bad signature, 404 unknown invoice, 400 when Midtrans is not enabled for the tenant.')
            ->setTags(['Payment webhooks'])
            ->addRequestBodyObject($this->body([
                'order_id' => 'Invoice number of the transaction',
                'status_code' => 'Midtrans status code',
                'gross_amount' => 'Gross amount as sent by Midtrans (string)',
                'signature_key' => 'sha512 signature to verify',
                'transaction_id' => 'Midtrans transaction id (stored as payment_reference)',
                'transaction_status' => 'capture, settlement, pending, deny, cancel, expire, ...',
                'fraud_status' => 'accept, challenge or deny',
            ], ['order_id', 'status_code', 'gross_amount', 'signature_key', 'transaction_status']));
    }

    private function xendit(Operation $operation): void
    {
        $operation->summary('Xendit payment callback')
            ->description('Called by Xendit. Authenticated with the `X-CALLBACK-TOKEN` header, compared in constant time with the tenant\'s configured callback token. `external_id` is the transaction invoice number. 403 on bad token, 422 on incomplete payload, 404 unknown invoice, 400 when Xendit is not enabled or has no token.')
            ->setTags(['Payment webhooks'])
            ->addParameters([
                (new Parameter('X-CALLBACK-TOKEN', 'header'))
                    ->required(true)
                    ->description('Xendit callback verification token')
                    ->setSchema(Schema::fromType(new StringType)),
            ])
            ->addRequestBodyObject($this->body([
                'id' => 'Xendit payment id (stored as payment_reference)',
                'external_id' => 'Invoice number of the transaction',
                'status' => 'PAID, SETTLED, EXPIRED, FAILED, ...',
            ], ['id', 'external_id', 'status']));
    }

    /** @param  array<string,string>  $fields  name => description (all strings) */
    private function body(array $fields, array $required): RequestBodyObject
    {
        $type = new ObjectType;
        foreach ($fields as $name => $description) {
            $type->addProperty($name, (new StringType)->setDescription($description));
        }
        $type->setRequired($required);

        return (new RequestBodyObject)->required()->setContent('application/json', Schema::fromType($type));
    }
}
