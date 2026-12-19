<?php

declare(strict_types=1);

namespace App\Providers;

use App\Contracts\CaptchaVerifier;
use App\Contracts\ResolvesCustomerSmsNumbers;
use App\Contracts\SmsTransport;
use App\Helpers\Toast;
use App\Listeners\LogAuthenticationEvent;
use App\Listeners\LogImpersonation;
use App\Listeners\LogPrivilegeChange;
use App\Listeners\PruneFailedFcmToken;
use App\Listeners\RecordCampaignMailDelivery;
use App\Listeners\RotateRememberToken;
use App\Mail\Transport\BrevoTransport;
use App\Models\BackupSetting;
use App\Models\Role;
use App\Models\SavedTableView;
use App\Models\StoredUpload;
use App\Models\User;
use App\Policies\RolePolicy;
use App\Policies\SavedTableViewPolicy;
use App\Policies\StoredUploadPolicy;
use App\Policies\UserPolicy;
use App\Rules\PasswordByteLength;
use App\Support\Api\ApiErrorBody;
use App\Support\Auth\GuestRedirect;
use App\Support\Captcha\ClientAddress;
use App\Support\DisplayTime;
use App\Support\Identity\TokenLifetime;
use App\Support\ProductionConfigCheck;
use App\Support\ProjectConfig;
use App\Support\Sms\NoCustomerSmsNumbers;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\DevCommands;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Request;
use Illuminate\Notifications\Events\NotificationFailed;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Inertia\ExceptionResponse;
use Inertia\Inertia;
use InvalidArgumentException;
use Lab404\Impersonate\Events\LeaveImpersonation;
use Lab404\Impersonate\Events\TakeImpersonation;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Spatie\Permission\Events\PermissionAttachedEvent;
use Spatie\Permission\Events\PermissionDetachedEvent;
use Spatie\Permission\Events\RoleAttachedEvent;
use Spatie\Permission\Events\RoleDetachedEvent;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Everything the foundation wires into the framework: global defaults,
 * authorization, the mail transport, Inertia, backup retention, push failures
 * and the security audit trail.
 *
 * Kept out of {@see AppServiceProvider} so a project can register its own
 * bindings, policies and listeners without editing a foundation file.
 */
final class FoundationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Before any boot(): the project's upload types and campaign channels
        // have to be in place before anything reads them.
        ProjectConfig::merge($this->app['config']);

        $this->app->singleton(ResolvesCustomerSmsNumbers::class, NoCustomerSmsNumbers::class);

        $this->bindDriver(SmsTransport::class, 'sms', 'SMS_DRIVER');
        $this->bindDriver(CaptchaVerifier::class, 'captcha', 'CAPTCHA_DRIVER');
    }

    public function boot(): void
    {
        DisplayTime::name();
        $this->configureDefaults();
        $this->configureAuthorization();
        $this->configureMailTransports();
        $this->configureInertia();
        $this->configureRateLimiting();
        GuestRedirect::register();
        $this->configureHealthChecks();

        // Run the Reverb WebSocket server alongside `php artisan dev` (the queue
        // worker is already registered by the framework). Broadcasting also
        // needs that worker, so realtime works out of the box in local dev.
        DevCommands::artisan('reverb:start', 'reverb');

        // And the scheduler, which nothing else starts in local dev. Without it
        // `push:dispatch-due` never runs, so a scheduled campaign sits in
        // `scheduled` forever and looks like a timezone bug rather than a
        // missing process.
        DevCommands::artisan('schedule:work', 'schedule');

        $this->configureBackupRetention();
        $this->configurePushNotifications();
        $this->configureSecurityAuditing();

        Sanctum::authenticateAccessTokensUsing(TokenLifetime::isValid(...));

        ProductionConfigCheck::enforce($this->app);
    }

    /**
     * Binds a contract to the class `{config}.drivers` lists under `{config}.driver`.
     *
     * @param  class-string  $contract
     */
    private function bindDriver(string $contract, string $config, string $env): void
    {
        $this->app->singleton($contract, function (Application $app) use ($contract, $config, $env): object {
            $name = (string) config("{$config}.driver");
            $class = config("{$config}.drivers.{$name}");

            if (is_string($class) && ! class_exists($class)) {
                throw new InvalidArgumentException("{$env} `{$name}` points at `{$config}.drivers.{$name}` = `{$class}`, which is not a class.");
            }

            $driver = is_string($class) ? $app->make($class) : null;

            return $driver instanceof $contract
                ? $driver
                : throw new InvalidArgumentException("{$env} `{$name}` is not a driver in config/{$config}.php `drivers` that implements {$contract}.");
        });
    }

    /**
     * Retire FCM tokens that Firebase rejects as permanently dead.
     */
    private function configurePushNotifications(): void
    {
        Event::listen(NotificationFailed::class, PruneFailedFcmToken::class);
        Event::listen(NotificationSent::class, RecordCampaignMailDelivery::class);
    }

    /**
     * Audit the security events that model observers can never see.
     *
     * owen-it/laravel-auditing records attribute changes. Privilege grants are
     * pivot writes, impersonation is session state, and authentication is
     * neither — so each is wired to an explicit listener here. The Spatie events
     * only fire because `permission.events_enabled` is on.
     */
    private function configureSecurityAuditing(): void
    {
        Event::listen(RoleAttachedEvent::class, [LogPrivilegeChange::class, 'handleRoleAttached']);
        Event::listen(RoleDetachedEvent::class, [LogPrivilegeChange::class, 'handleRoleDetached']);
        Event::listen(RoleAttachedEvent::class, RotateRememberToken::class);
        Event::listen(RoleDetachedEvent::class, RotateRememberToken::class);
        Event::listen(PermissionAttachedEvent::class, [LogPrivilegeChange::class, 'handlePermissionAttached']);
        Event::listen(PermissionDetachedEvent::class, [LogPrivilegeChange::class, 'handlePermissionDetached']);

        Event::listen(TakeImpersonation::class, [LogImpersonation::class, 'handleTake']);
        Event::listen(LeaveImpersonation::class, [LogImpersonation::class, 'handleLeave']);

        Event::listen(Login::class, [LogAuthenticationEvent::class, 'handleLogin']);
        Event::listen(Logout::class, [LogAuthenticationEvent::class, 'handleLogout']);
        Event::listen(Failed::class, [LogAuthenticationEvent::class, 'handleFailed']);
        Event::listen(Lockout::class, [LogAuthenticationEvent::class, 'handleLockout']);
        Event::listen(PasswordReset::class, [LogAuthenticationEvent::class, 'handlePasswordReset']);
    }

    /**
     * Register global authorization rules.
     *
     * The super-admin (the `admin` role) bypasses every gate/permission check.
     * Returning `null` for everyone else lets the normal Spatie permission
     * resolution proceed. This replaces ad-hoc "exclude the admin role by name"
     * filtering across controllers.
     */
    private function configureAuthorization(): void
    {
        // A saved view is personal state: the super-admin may not edit another
        // user's, so its policy is the only thing that decides.
        Gate::before(fn (User $user, string $ability, array $arguments): ?bool => $user->isSuperAdmin()
            && ! ($arguments[0] ?? null) instanceof SavedTableView ? true : null);

        Gate::policy(Role::class, RolePolicy::class);
        Gate::policy(SavedTableView::class, SavedTableViewPolicy::class);
        Gate::policy(StoredUpload::class, StoredUploadPolicy::class);
        Gate::policy(User::class, UserPolicy::class);
    }

    /**
     * Apply the UI-managed retention window to spatie/laravel-backup's cleanup
     * strategy. Console-only so it also takes effect in the `backup:clean`
     * subprocess the scheduler spawns; web requests skip the extra query.
     */
    private function configureBackupRetention(): void
    {
        if (! $this->app->runningInConsole() || ! BackupSetting::isConfigured()) {
            return;
        }

        // Read without creating. `current()` is a firstOrCreate, so calling it
        // here made booting any console command write a settings row and an
        // audit entry for it — before any test transaction is open, and on first
        // boot in production. When no row exists yet the packaged default stands.
        $keepDays = BackupSetting::query()->value('keep_days');

        if ($keepDays === null) {
            return;
        }

        config([
            'backup.cleanup.default_strategy.keep_all_backups_for_days' => (int) $keepDays,
        ]);
    }

    /**
     * Register the Brevo Symfony Mailer transport under the `brevo` driver.
     *
     * With this in place, `MAIL_MAILER=brevo` sends every Mailable and mailed
     * notification through Brevo's transactional API — no other code changes.
     *
     * @see BrevoTransport
     */
    private function configureMailTransports(): void
    {
        Mail::extend('brevo', fn (array $config): BrevoTransport => new BrevoTransport(
            $this->app->make(HttpFactory::class),
            (string) ($config['key'] ?? ''),
            (string) ($config['endpoint'] ?? 'https://api.brevo.com/v3/smtp/email'),
        ));
    }

    /**
     * Encrypt the client-side history state, and render a styled Inertia error
     * page for common HTTP errors in production.
     *
     * History encryption matters here because every panel page carries user
     * PII, role assignments, and impersonation state in its props. Without it
     * the browser keeps those props in unencrypted history state, so pressing
     * Back after logging out re-renders the previous user's data. Paired with
     * `Inertia::clearHistory()` on logout and on leaving an impersonation
     * session. It relies on `window.crypto.subtle`, which needs a secure
     * context — already guaranteed in production by essentials' ForceScheme.
     *
     * For errors, local/testing keep Laravel's default (and Inertia's error
     * modal) so stack traces stay visible while debugging.
     */
    private function configureInertia(): void
    {
        Inertia::encryptHistory();

        // Inertia registers the app's single `respondUsing` callback here, which
        // replaces the one in bootstrap/app.php, so the API error body is
        // decorated in this callback too.
        Inertia::handleExceptionsUsing(function (ExceptionResponse $response): ExceptionResponse|SymfonyResponse|null {
            if ($response->request->is('api/*')) {
                return ApiErrorBody::decorate($response->response, $response->exception, $response->request);
            }

            // A 419 is not a valid Inertia response, so redirect with a flash toast.
            if ($response->statusCode() === 419) {
                Toast::warning('Your session expired. Please try again.');

                return back();
            }

            if ($this->app->environment(['local', 'testing'])) {
                return null;
            }

            if (in_array($response->statusCode(), [403, 404, 500, 503], true)) {
                return $response
                    ->render('errors/error', ['status' => $response->statusCode()])
                    ->withSharedData();
            }

            return null;
        });
    }

    /**
     * One named limiter per purpose, never `throttle:N,M`: the inline form keys
     * the bucket by user id (a guest's by domain and IP) alone, so every inline
     * route shares one counter and a burst of uploads would lock the user out of
     * confirming a password. `password-check` covers every route that checks the
     * current password, so splitting them never multiplies the guesses allowed.
     */
    private function configureRateLimiting(): void
    {
        $perMinute = [
            'drafts' => 60,
            'table-views' => 60,
            'search' => 120,
            'impersonate' => 5,
            'password-reset' => 6,
            'password-check' => 6,
            'uploads' => 60,
            'devices' => 30,
            'device-heartbeat' => 60,
            'inbox' => 120,
            'exports' => 10,
            'campaign-preview' => 60,
            'admin-lookups' => 60,
        ];

        // Bounds the volume of staff sign-ins (and so CAPTCHA provider calls) from one
        // address, an IPv6 one by its /64. The `email|ip` lockout keeps the finer limit.
        RateLimiter::for('login', fn (Request $request): Limit => Limit::perMinute(20)
            ->by('login|'.ClientAddress::key($request->ip())));

        // Per subject and channel, not per IP: a mail client unsubscribing many readers
        // shares an address, and one reader's link must not lock out the others. A bad
        // signature has no trustworthy subject, so those requests share a per-IP bucket
        // instead of spending (or being used to exhaust) a real subject's allowance.
        RateLimiter::for('unsubscribe', fn (Request $request): Limit => $request->hasValidSignature()
            ? Limit::perMinute(10)->by('unsubscribe|'.($request->route('user') ?? $request->route('customer')).'|'.$request->route('channel'))
            : Limit::perMinute(10)->by('unsubscribe-invalid|'.ClientAddress::key($request->ip())));

        foreach ($perMinute as $name => $maxAttempts) {
            RateLimiter::for($name, fn (Request $request): Limit => Limit::perMinute($maxAttempts)
                ->by($name.'|'.($request->user()?->getAuthIdentifier() ?? ClientAddress::key($request->ip()))));
        }
    }

    private function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        // Every password-setting path calls Password::default(), so the byte
        // limit lives here rather than in each form request.
        Password::defaults(fn (): Password => (app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : Password::min(8))
            ->rules([new PasswordByteLength]),
        );
    }

    /**
     * Fail `/up` when a dependency is down, so load balancers stop routing here.
     */
    private function configureHealthChecks(): void
    {
        Event::listen(DiagnosingHealth::class, function (): void {
            DB::select('select 1');

            $key = 'health:cache-probe';

            Cache::put($key, true, 10);

            if (! Cache::get($key)) {
                throw new RuntimeException('Cache round-trip failed.');
            }
        });
    }
}
