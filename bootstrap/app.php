<?php

declare(strict_types=1);

use App\Http\Middleware\AddContentSecurityPolicy;
use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\EnsureCustomer;
use App\Http\Middleware\EnsureMainUser;
use App\Http\Middleware\EnsureNotCustomer;
use App\Http\Middleware\EnsurePanelAccess;
use App\Http\Middleware\EnsureSignInCode;
use App\Http\Middleware\EnsureStaffIsActive;
use App\Http\Middleware\EnsureStaffPasswordReset;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\Idempotent;
use App\Http\Middleware\RejectDuringMaintenance;
use App\Http\Middleware\RejectMethodOverride;
use App\Http\Middleware\RequirePasswordForInertia;
use App\Http\Middleware\SetApiLocale;
use App\Http\Middleware\SetVendorContext;
use App\Http\Middleware\SetWebLocale;
use App\Http\Middleware\TrustConfiguredProxies;
use App\Providers\FoundationServiceProvider;
use App\Providers\MobileApiServiceProvider;
use App\Support\Api\ApiErrorBody;
use App\Support\Api\ApiException;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Session\Middleware\AuthenticateSession;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    // Registered here rather than in bootstrap/providers.php, which the
    // project owns: the foundation's wiring must boot first, and a project
    // must be free to edit its own provider list.
    ->withProviders([FoundationServiceProvider::class, MobileApiServiceProvider::class])
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    // Every listener is bound explicitly in FoundationServiceProvider, which is
    // greppable and fails loudly on a method rename. Laravel also scans
    // `app/Listeners` by default, so leaving discovery on bound all of them a
    // second time and wrote every security audit row twice.
    ->withEvents(discover: false)
    ->withMiddleware(function (Middleware $middleware): void {
        // `viewer_timezone` is written by the browser, so it cannot be encrypted.
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state', 'viewer_timezone']);

        $middleware->web(append: [
            // Makes `Auth::logoutOtherDevices()` actually evict. Without it that
            // call only re-hashes the password and fires an event — the eviction
            // itself lives here, comparing each session's stored password hash
            // against the user's current one. A session missing the hash is
            // stamped rather than logged out, so existing sessions survive the
            // rollout. Driver-agnostic, unlike deleting `sessions` rows by hand.
            //
            // One property worth knowing: this early-returns when there is no
            // authenticated user yet, which is the case on the login request
            // itself — so the stamp lands on the FIRST request after login, and
            // a password changed inside that window is not detected.
            AuthenticateSession::class,
            HandleAppearance::class,
            // Evicts a session whose user was disabled after they signed in, so
            // the status switch revokes access immediately rather than at expiry.
            EnsureUserIsActive::class,
            // QUE ZONE: scopes every vendor-owned query to the user's vendor.
            SetVendorContext::class,
            EnsureSignInCode::class,
            SetWebLocale::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        // Global, not on the `api` group: a 404 for an unknown `api/*` path never
        // reaches route middleware but still has to carry the request id.
        //
        // The CSP middleware is global for the same reason: an unmatched route or a
        // maintenance 503 renders an error page without touching the web group, and
        // that page's scripts still need the nonce and the header. Prepended so it
        // wraps PreventRequestsDuringMaintenance, and so the nonce exists before
        // any view renders (`@vite` stamps it onto the app's own script tags).
        // AssignRequestId is prepended last, which keeps it outermost.
        $middleware->prepend(AddContentSecurityPolicy::class);
        $middleware->prepend(AssignRequestId::class);
        // Before binding and throttling, so their 404 and 429 pages render in the user's language.
        $middleware->prependToPriorityList(before: ThrottleRequests::class, prepend: SetWebLocale::class);
        // Route-model binding must already see the vendor scope, or every vendor record would bind as a 404.
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: SetVendorContext::class);
        // Maintenance must answer before `auth:sanctum` turns an expired token into a 401.
        $middleware->prependToPriorityList(before: AuthenticatesRequests::class, prepend: RejectDuringMaintenance::class);
        $middleware->api(append: [SetApiLocale::class, RejectMethodOverride::class]);

        // Reads `config('proxies.trusted')` per request; see the class for why
        // `$middleware->trustProxies()` cannot.
        $middleware->replace(TrustProxies::class, TrustConfiguredProxies::class);

        // Enables Laravel Precognition for real-time form validation.
        $middleware->alias([
            'precognitive' => HandlePrecognitiveRequests::class,
            'panel' => EnsurePanelAccess::class,
            'main' => EnsureMainUser::class,
            'customer' => EnsureCustomer::class,
            'customer.not' => EnsureNotCustomer::class,
            'mobile.maintenance' => RejectDuringMaintenance::class,
            'idempotent' => Idempotent::class,
            'staff.active' => EnsureStaffIsActive::class,
            'staff.reset' => EnsureStaffPasswordReset::class,
            // Inertia writes get a 423 the client answers with a dialog; the stock middleware would redirect a POST into a dead end.
            'password.confirm' => RequirePasswordForInertia::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // `api/*` is the stateless public API; `internal/*` is the browser's own
        // XHR surface. Both speak JSON, so neither may fall through to an HTML
        // or Inertia error page. A Precognition request (XForm live validation)
        // on any route expects a 422 with field errors, never a redirect.
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request): bool => $request->is('api/*')
                || $request->is('internal/*')
                || $request->isAttemptingPrecognition(),
        );

        // Laravel never reports an `HttpException`, so an `ApiException` at 500 or
        // above would vanish from the log. Lift the rule for it alone: it decides
        // for itself in `report()`, and every other `HttpException` stays unreported.
        $exceptions->stopIgnoring(HttpException::class);
        $exceptions->dontReportWhen(fn (Throwable $exception): bool => $exception instanceof HttpException && ! $exception instanceof ApiException);

        // Laravel keeps ONE respond callback, so the API error decoration lives here.
        $exceptions->respond(fn (Response $response, Throwable $exception, Request $request): Response => ApiErrorBody::decorate($response, $exception, $request));
    })->create();
