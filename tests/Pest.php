<?php

declare(strict_types=1);

use App\Enums\FoundationPanel;
use App\Enums\FoundationRole;
use App\Support\Roles;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(Tests\TestCase::class)
    ->use(Illuminate\Foundation\Testing\RefreshDatabase::class)
    // Sensitive routes (impersonation, role/user writes, backup download) carry
    // the `password.confirm` step-up. Pre-stamping the session keeps every other
    // feature test exercising the behaviour it was written for; the step-up
    // itself is covered explicitly in Feature/Auth/ConfirmPasswordTest.php,
    // which clears the stamp via `forgetPasswordConfirmation()`.
    ->beforeEach(fn () => test()->withSession(['auth.password_confirmed_at' => time()]))
    ->in('Feature');

/*
 * The throwaway demo (the Products resource and the Staff persona) is grouped so
 * the foundation's own suite can be run without it:
 *
 *     php artisan test --exclude-group=demo
 *
 * That is what proves the template still stands up once `foundation:init`
 * deletes the demo; the CI `starter` job runs the real thing. Project-owned tests live in Feature/Project.
 */
pest()->group('demo')->in('Feature/Demo', 'Unit/Demo');

/*
 * Browser tests drive a real Chromium through Playwright. They need built
 * assets and a browser binary, and they are slower and flakier than everything
 * else here, so they are grouped and kept out of the default run:
 *
 *     php artisan test --exclude-group=browser     # what CI's backend job runs
 *     php artisan test --group=browser             # the browser job
 *
 * They deliberately do NOT use RefreshDatabase: the page is fetched by a real
 * HTTP request from another process, which cannot see rows written inside this
 * process's open transaction.
 */
/**
 * An admin whose credentials work at the real login form.
 *
 * `actingAsAdmin()` is useless to a browser test: it authenticates THIS
 * process, and the page is fetched by another one. The session has to be
 * established by actually signing in.
 */
function browserAdmin(string $password = 'password'): App\Models\User
{
    $user = App\Models\User::factory()->create([
        'password' => $password,
        'status' => App\Enums\StatusEnum::Enabled->value,
    ]);

    $user->assignRole(makePanelRole(FoundationRole::Admin->value, FoundationPanel::Admin, true));

    return $user;
}

/** Width, height and whether the device has a coarse pointer. */
dataset('sweep viewports', [
    'phone 360' => [360, 740, true],
    'phone 390' => [390, 844, true],
    'tablet 768' => [768, 1024, true],
    'tablet 820' => [820, 1180, true],
    'laptop 1024' => [1024, 768, false],
    'laptop 1280' => [1280, 800, false],
    'desktop 1440' => [1440, 900, false],
    'desktop 1920' => [1920, 1080, false],
]);

/** Drive the real login form, and return the page it lands on. */
function signInBrowser(App\Models\User $user, string $password = 'password'): mixed
{
    return visit('/login')
        ->fill('email', $user->email)
        ->fill('password', $password)
        ->press('Log in');
}

/*
 * pest-plugin-browser runs `@rmdir(tests/Browser/Traces)` at the start of every
 * browser run without checking that the directory exists (its Screenshot
 * cleanup does check). PHPUnit counts that suppressed rmdir warning, so each
 * run reported "1 warning" with no details. An empty directory lets the rmdir
 * succeed; the plugin removes it again straight after.
 */
if (! is_dir(__DIR__.'/Browser/Traces')) {
    mkdir(__DIR__.'/Browser/Traces');
}

/*
 * The plugin waits 5 s for an assertion by default. A page that defers props
 * behind a fresh Vite build can take longer than that on a busy machine, and
 * the test then fails on load time, not on behaviour.
 */
pest()->browser()->timeout(15_000);

pest()->extend(Tests\TestCase::class)
    // Truncation, not RefreshDatabase. The page is fetched over real HTTP by a
    // SEPARATE process, which cannot see rows written inside this process's
    // open transaction — so the usual wrapping transaction makes every fixture
    // invisible to the browser. Truncation commits, then clears between tests.
    ->use(Illuminate\Foundation\Testing\DatabaseTruncation::class)
    ->group('browser')
    ->in('Browser');

/*
 * This project's own test helpers. Kept in a separate file so helpers
 * can be added without touching this one.
 */
require_once __DIR__.'/Project/helpers.php';

/**
 * Skip a check that only makes sense in the template repo.
 *
 * These assert things about the template's own consistency, such as the
 * committed OpenAPI file and the rule globs. `foundation:init` deletes
 * the starter manifest, so in a project they skip instead of becoming noise.
 */
function onlyInTemplate(): void
{
    if (! file_exists(base_path('stubs/starter.json'))) {
        test()->markTestSkipped('Only meaningful in the template repo.');
    }
}

/**
 * Skip a privacy check that nobody has opted into.
 *
 * The module is dormant by default (config/privacy.php). The template still
 * holds itself to these — its own registry has to stay honest, or what a project
 * enables would be incomplete — but a project that has not set PRIVACY_ENABLED
 * is not failed by a rule it has not adopted.
 *
 * This guards ENFORCEMENT only. The machinery tests (erasure, export, scrubbing)
 * run either way, because a dormant module still has to answer a request.
 */
function skipUnlessPrivacyEnforced(): void
{
    if (config('privacy.enabled')) {
        return;
    }

    onlyInTemplate();
}

pest()->extend(Tests\TestCase::class)
    ->in('Unit');

/*
 * Arch tests inspect the source tree, not the database, so they get neither
 * RefreshDatabase nor the password-confirmation stamp.
 */
pest()->in('Arch');

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/**
 * Drop the password-confirmation stamp so the next request hits the
 * `password.confirm` middleware (see the `beforeEach` above).
 */
function forgetPasswordConfirmation(): void
{
    test()->session(['auth.password_confirmed_at' => null]);
}

/**
 * Create (or reuse) a panel-scoped role with the full permission set. Roles
 * aren't seeded under RefreshDatabase, so tests build the ones they need.
 */
function makePanelRole(string $name, App\Contracts\Panel $panel, bool $canDelegate = false, ?int $level = null): App\Models\Role
{
    foreach (App\Enums\PermissionEnum::all() as $permission) {
        Spatie\Permission\Models\Permission::findOrCreate($permission, 'web');
    }

    $role = App\Models\Role::findOrCreate($name, 'web');
    $role->forceFill([
        'panel' => $panel->value,
        'can_delegate' => $canDelegate,
        // Built-in roles carry their code-defined level; sub-roles pass one in.
        'level' => $level ?? Roles::tryFrom($name)?->level() ?? 0,
    ])->save();
    $role->syncPermissions(App\Enums\PermissionEnum::all());

    app(Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

    return $role;
}

/**
 * A super-admin (the `admin` role) user, acting as the current user. Bypasses
 * every gate via Gate::before and belongs to the admin panel.
 */
function actingAsAdmin(): App\Models\User
{
    $user = App\Models\User::factory()->create();
    $user->assignRole(makePanelRole(FoundationRole::Admin->value, FoundationPanel::Admin, true));

    test()->actingAs($user);

    return $user;
}

/**
 * Bind a fake FCM transport so tests exercise the real send path without
 * credentials. `$responder` returns the SendReport to answer each token with.
 */
function fakeMessaging(?Closure $responder = null): void
{
    config(['push.enabled' => true]);

    $responder ??= static fn (string $token) => tokenDelivered($token);

    app()->instance(Kreait\Firebase\Contract\Messaging::class, new class($responder) implements Kreait\Firebase\Contract\Messaging
    {
        /** @var list<array{topic: string, tokens: array<int, string>}> */
        public array $topicSubscriptions = [];

        /** @var list<array{topic: string, tokens: array<int, string>}> */
        public array $topicUnsubscriptions = [];

        /** @var array<string, string> Token => the error Firebase answers a topic change for it with. */
        public array $refusedTokens = [];

        /** The error string Firebase answers a whole topic request with, in place of the per-token map. */
        public ?string $rejectedRequest = null;

        /** Answer with no result for the topic at all. */
        public bool $answersNothing = false;

        /** @var list<mixed> */
        public array $topicSends = [];

        public function __construct(private Closure $responder) {}

        public function sendMulticast(mixed $message, mixed $registrationTokens, bool $validateOnly = false): Kreait\Firebase\Messaging\MulticastSendReport
        {
            $items = [];

            foreach ((array) $registrationTokens as $token) {
                $items[] = ($this->responder)((string) $token);
            }

            return Kreait\Firebase\Messaging\MulticastSendReport::withItems($items);
        }

        public function send(mixed $message, bool $validateOnly = false): array
        {
            $this->topicSends[] = $message;

            return ['name' => 'projects/test/messages/1'];
        }

        public function sendAll(mixed $messages, bool $validateOnly = false): Kreait\Firebase\Messaging\MulticastSendReport
        {
            return Kreait\Firebase\Messaging\MulticastSendReport::withItems([]);
        }

        public function subscribeToTopic(mixed $topic, mixed $registrationTokenOrTokens): array
        {
            $this->topicSubscriptions[] = ['topic' => (string) $topic, 'tokens' => (array) $registrationTokenOrTokens];

            return $this->topicAnswer($topic, $registrationTokenOrTokens);
        }

        public function validate(mixed $message): array
        {
            return [];
        }

        public function validateRegistrationTokens(mixed $registrationTokenOrTokens): array
        {
            return [];
        }

        public function subscribeToTopics(iterable $topics, mixed $registrationTokenOrTokens): array
        {
            return [];
        }

        public function unsubscribeFromTopic(mixed $topic, mixed $registrationTokenOrTokens): array
        {
            $this->topicUnsubscriptions[] = ['topic' => (string) $topic, 'tokens' => (array) $registrationTokenOrTokens];

            return $this->topicAnswer($topic, $registrationTokenOrTokens);
        }

        public function unsubscribeFromTopics(array $topics, mixed $registrationTokenOrTokens): array
        {
            return [];
        }

        public function unsubscribeFromAllTopics(mixed $registrationTokenOrTokens): array
        {
            return [];
        }

        public function getAppInstance(mixed $registrationToken): Kreait\Firebase\Messaging\AppInstance
        {
            throw new RuntimeException('Not needed in tests.');
        }

        /** @return array<string, array<string, string>> */
        private function topicAnswer(mixed $topic, mixed $tokens): array
        {
            if ($this->answersNothing) {
                return [];
            }

            if ($this->rejectedRequest !== null) {
                return [(string) $topic => $this->rejectedRequest];
            }

            $answer = [];

            foreach ((array) $tokens as $token) {
                $answer[(string) $token] = $this->refusedTokens[(string) $token] ?? 'OK';
            }

            return [(string) $topic => $answer];
        }
    });
}

/**
 * The fake Messaging instance bound by {@see fakeMessaging()}, for asserting on
 * the topic subscribe/unsubscribe calls it recorded.
 */
function messagingSpy(): Kreait\Firebase\Contract\Messaging
{
    return app(Kreait\Firebase\Contract\Messaging::class);
}

function tokenDelivered(string $token): Kreait\Firebase\Messaging\SendReport
{
    return Kreait\Firebase\Messaging\SendReport::success(
        Kreait\Firebase\Messaging\MessageTarget::with(Kreait\Firebase\Messaging\MessageTarget::TOKEN, $token),
        ['name' => 'projects/test/messages/1'],
    );
}

/**
 * A permanently dead token: the device must be retired.
 */
function tokenDead(string $token): Kreait\Firebase\Messaging\SendReport
{
    return Kreait\Firebase\Messaging\SendReport::failure(
        Kreait\Firebase\Messaging\MessageTarget::with(Kreait\Firebase\Messaging\MessageTarget::TOKEN, $token),
        new Kreait\Firebase\Exception\Messaging\NotFound('Requested entity was not found.'),
    );
}

/**
 * A transient failure: the device is fine and must not be retired.
 */
function tokenTransient(string $token): Kreait\Firebase\Messaging\SendReport
{
    return Kreait\Firebase\Messaging\SendReport::failure(
        Kreait\Firebase\Messaging\MessageTarget::with(Kreait\Firebase\Messaging\MessageTarget::TOKEN, $token),
        new Kreait\Firebase\Exception\Messaging\ServerUnavailable('The service is currently unavailable.'),
    );
}

/**
 * The push channel's delivery row for a campaign. Reach and per-channel
 * counters live here now, not on the campaign itself.
 */
function fcmDelivery(App\Models\NotificationCampaign $campaign): App\Models\CampaignChannelDelivery
{
    return $campaign->deliveries()
        ->where('channel', App\Enums\CampaignChannelEnum::Fcm->value)
        ->sole();
}

/**
 * A user in the admin panel holding only the given permissions.
 *
 * Lives here rather than in a test file: `--parallel` splits files across
 * processes, and a helper declared in one is undefined in the others.
 *
 * @param  array<int, string>  $permissions
 */
function adminUserWith(array $permissions): App\Models\User
{
    foreach (App\Enums\PermissionEnum::all() as $permission) {
        Spatie\Permission\Models\Permission::findOrCreate($permission, 'web');
    }

    $role = App\Models\Role::findOrCreate('limited-admin', 'web');
    $role->forceFill(['panel' => FoundationPanel::Admin->value, 'can_delegate' => false, 'level' => 10])->save();
    $role->syncPermissions($permissions);

    app(Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

    $user = App\Models\User::factory()->create();
    $user->assignRole($role);

    return $user;
}

/**
 * A fresh bearer token for a customer, the way the mobile app holds one:
 * ability `customer`, named after the device.
 */
function customerToken(App\Models\Customer $customer, string $device = 'test-device'): string
{
    return $customer->createToken($device, ['customer'])->plainTextToken;
}

/**
 * Authorization headers for a customer API call.
 *
 * @return array<string, string>
 */
function customerHeaders(App\Models\Customer $customer, string $device = 'test-device'): array
{
    return ['Authorization' => 'Bearer '.customerToken($customer, $device)];
}

/**
 * Sanctum's request guard remembers the first user it resolves for the life of
 * the app, and a feature test reuses one app across requests. Call this between
 * two requests that switch, revoke, disable or expire a token, or the second
 * request is authenticated by the first one's memory.
 */
function forgetAuthGuards(): void
{
    app('auth')->forgetGuards();
    // shouldUse() writes `auth.defaults.guard`, so an earlier request's guard would stay the default for the
    // next one, and reading the config back would only return it. The file holds the real default.
    app('auth')->shouldUse((require config_path('auth.php'))['defaults']['guard']);
}

/**
 * An in-app notification for a customer.
 *
 * @param  array<string, mixed>  $overrides
 */
function customerNotification(App\Models\Customer $customer, array $overrides = []): Illuminate\Notifications\DatabaseNotification
{
    /** @var Illuminate\Notifications\DatabaseNotification */
    return $customer->notifications()->create([
        'id' => (string) Illuminate\Support\Str::uuid(),
        'type' => 'App\\Notifications\\CampaignInApp',
        'data' => ['title' => 'Hello', 'body' => 'World'],
        ...$overrides,
    ]);
}

/**
 * A user of a test-only login panel (see Tests\Fixtures\Enums\LoginPanel).
 *
 * @param  array<string, mixed>  $attributes
 */
function loginPanelUser(Tests\Fixtures\Enums\LoginPanel $panel, array $attributes = []): App\Models\User
{
    App\Support\Panels::registerForTests(...Tests\Fixtures\Enums\LoginPanel::cases());

    $user = App\Models\User::factory()->create($attributes);
    $user->assignRole(makePanelRole("{$panel->value}-member", $panel, false, 1));

    return $user;
}

/** The code in the one mail just sent, which the mail faker kept unrendered. */
function mailedCode(): string
{
    preg_match('/\b(\d{6})\b/', strip_tags(Illuminate\Support\Facades\Mail::sent(App\Mail\OneTimeCodeMail::class)->last()->render()), $match);

    return $match[1];
}

/** A user of the given vendor, optionally with one of the vendor's own job roles. */
function vendorUser(App\Models\Vendor $vendor, App\Enums\ProjectRole $role, ?string $vendorRole = null): App\Models\User
{
    $user = App\Models\User::factory()->create(['vendor_id' => $vendor->id]);
    $user->assignRole($role->value);

    if ($vendorRole !== null) {
        inVendor($vendor, fn () => $user->staffProfile()->create([
            'vendor_role_id' => App\Models\VendorRole::query()->where('name', $vendorRole)->value('id'),
        ]));
    }

    return $user;
}

function inVendor(App\Models\Vendor $vendor, Closure $callback): mixed
{
    return app(App\Support\Tenancy\VendorContext::class)->run($vendor, $callback);
}

/**
 * A valid intake for the starter laptop service type: one item.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function intake(App\Models\ServiceType $type, array $overrides = []): array
{
    return [
        'service_type_id' => $type->uuid,
        'customer' => ['name' => 'Ravi Kumar', 'phone' => '+971 50 123 4567', 'email' => 'ravi@example.test', 'preferred_language' => 'en', 'recording_consent' => false],
        'items' => [[
            'item_type' => 'Laptop',
            'brand' => 'Dell',
            'model' => 'Latitude 5420',
            'identifier' => 'SN123',
            'accessories' => ['Charger'],
            'problem' => 'Screen flickers',
        ]],
        'custom_fields' => ['under_warranty' => false],
        ...$overrides,
    ];
}

/**
 * Walks a ticket forward, writing the record each step needs, until it reaches
 * `$to`. The user must be a Vendor Admin of the ticket's shop.
 */
function advance(App\Models\Vendor $vendor, App\Models\Ticket $ticket, App\Enums\TicketStatus $to, App\Models\User $user): App\Models\Ticket
{
    return inVendor($vendor, function () use ($ticket, $to, $user): App\Models\Ticket {
        $records = App\Support\Tickets\TicketRecords::class;
        $workflow = App\Support\Tickets\TicketWorkflow::class;

        while ($ticket->refresh()->status !== $to) {
            $next = match ($ticket->status) {
                App\Enums\TicketStatus::Intake => App\Enums\TicketStatus::Inspection,
                App\Enums\TicketStatus::Inspection => App\Enums\TicketStatus::Estimate,
                App\Enums\TicketStatus::Estimate => App\Enums\TicketStatus::Approval,
                App\Enums\TicketStatus::Approval => App\Enums\TicketStatus::Repair,
                App\Enums\TicketStatus::Repair => App\Enums\TicketStatus::Testing,
                App\Enums\TicketStatus::Testing => App\Enums\TicketStatus::Handover,
                default => throw new LogicException("Cannot advance from {$ticket->status->value}."),
            };

            match ($ticket->status) {
                App\Enums\TicketStatus::Intake => $ticket->assigned_to ?? $ticket->update(['assigned_to' => $user->id]),
                App\Enums\TicketStatus::Inspection => $records::inspect($ticket, 'Bad panel', $user),
                App\Enums\TicketStatus::Estimate => $records::estimate($ticket, [['kind' => 'part', 'description' => 'Panel', 'unit_price' => '300']], null, $user),
                App\Enums\TicketStatus::Approval => $ticket->currentApproval() ?? $records::approve($ticket, 'approved', 'Ravi', 'phone', null, $user),
                App\Enums\TicketStatus::Repair => $records::repair($ticket, 'Replaced the panel', $user),
                App\Enums\TicketStatus::Testing => $records::test($ticket, 'passed', null, $user),
                default => null,
            };

            $workflow::move($ticket, $next, $user);
        }

        return $ticket;
    });
}
