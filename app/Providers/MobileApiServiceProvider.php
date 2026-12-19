<?php

declare(strict_types=1);

namespace App\Providers;

use App\Enums\FoundationApiError;
use App\Enums\ProjectApiError;
use App\Models\Customer;
use App\Support\Captcha\ClientAddress;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\Operation;
use Dedoc\Scramble\Support\Generator\RequestBodyObject;
use Dedoc\Scramble\Support\Generator\Schema;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use Dedoc\Scramble\Support\Generator\Types\ObjectType;
use Dedoc\Scramble\Support\Generator\Types\StringType;
use Dedoc\Scramble\Support\RouteInfo;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

/**
 * Wiring for the customer (mobile) API that belongs in a provider rather than a
 * route file: the named rate limiters.
 *
 * Named rather than `throttle:60,1` because the inline form keys authenticated
 * requests by the numeric id, so staff user #1 and customer #1 would share a
 * bucket.
 */
final class MobileApiServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // In register(), not boot(): Scramble decides whether to mount its docs
        // routes while it boots, and every provider registers before any boots.
        // The default docs routes are skipped on purpose: the OpenAPI file is
        // committed, and a `/docs/api` web route would ship to every project.
        Scramble::ignoreDefaultRoutes();
    }

    public function boot(): void
    {
        $this->configureApiDocs();

        // Runs after `auth:sanctum`, so `user()` is the customer; anonymous
        // callers fall back to their IP.
        RateLimiter::for('mobile-api', fn (Request $request): Limit => Limit::perMinute(60)
            ->by($this->identity($request)));

        // Public auth routes. Login additionally keeps the 5-attempt `email|ip`
        // lockout, so this only bounds volume from one address.
        RateLimiter::for('mobile-auth', fn (Request $request): Limit => Limit::perMinute(10)
            ->by('auth|'.ClientAddress::key($request->ip())));

        // Registration runs on every app start and token refresh, so it gets a
        // tighter bucket than the rest of the customer API.
        RateLimiter::for('mobile-devices', fn (Request $request): Limit => Limit::perMinute(30)
            ->by('devices|'.$this->identity($request)));

        // The staff api/v1 device route: one bucket per staff user, never shared with a customer id.
        RateLimiter::for('staff-devices', fn (Request $request): Limit => Limit::perMinute(30)
            ->by('staff-devices|'.($request->user()?->getAuthIdentifier() ?? ClientAddress::key($request->ip()))));

        // Every other staff api/v1 route: one bucket per staff user.
        RateLimiter::for('staff-api', fn (Request $request): Limit => Limit::perMinute(60)
            ->by('staff-api|'.($request->user()?->getAuthIdentifier() ?? ClientAddress::key($request->ip()))));

        // Public routes the app calls before it has a token: one bucket per IP.
        RateLimiter::for('mobile-public', fn (Request $request): Limit => Limit::perMinute((int) config('mobile.rate_limits.public'))
            ->by('public|'.ClientAddress::key($request->ip())));
    }

    /**
     * Document only the mobile surface. The staff `api/v1` endpoints and the
     * browser's `internal/*` routes are not part of the contract the Flutter app
     * is generated from.
     */
    private function configureApiDocs(): void
    {
        Scramble::configure()
            ->routes(fn (Route $route): bool => Str::startsWith($route->uri(), ['api/v1/customer', 'api/v1/app']))
            ->withOperationTransformers($this->moveDeletePasswordToBody(...))
            ->withDocumentTransformers(function (OpenApi $openApi): void {
                $openApi->secure(SecurityScheme::http('bearer'));
                $openApi->components->addSchema('ApiError', $this->apiErrorSchema());
            });
    }

    /**
     * Scramble documents every DELETE input as a query parameter, which made the
     * generated client send the account password in the URL. The server reads it
     * from the JSON body, so the contract says so.
     */
    private function moveDeletePasswordToBody(Operation $operation, RouteInfo $routeInfo): void
    {
        if ($routeInfo->route->getName() !== 'api.v1.customer.me.destroy') {
            return;
        }

        $operation->parameters = [];
        $operation->addRequestBodyObject(
            RequestBodyObject::make()
                ->setContent('application/json', Schema::fromType(
                    (new ObjectType)->addProperty('password', new StringType)->setRequired(['password'])
                ))
                ->required()
        );
    }

    /** The body of every `api/*` error; `code` lists every case a client can meet. */
    private function apiErrorSchema(): Schema
    {
        $codes = array_map(
            static fn (FoundationApiError|ProjectApiError $code): string => $code->value,
            [...FoundationApiError::cases(), ...ProjectApiError::cases()],
        );

        return Schema::fromType(
            (new ObjectType)
                ->addProperty('message', new StringType)
                ->addProperty('code', (new StringType)->enum($codes))
                ->addProperty('meta', (new ObjectType)->nullable(true))
                ->addProperty('errors', new ObjectType)
                ->addProperty('request_id', new StringType)
                ->setRequired(['message', 'code', 'meta', 'request_id'])
        );
    }

    private function identity(Request $request): string
    {
        $user = $request->user();

        return $user instanceof Customer ? 'customer|'.$user->uuid : 'ip|'.ClientAddress::key($request->ip());
    }
}
