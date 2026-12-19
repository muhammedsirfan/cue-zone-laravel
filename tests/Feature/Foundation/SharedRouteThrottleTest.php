<?php

declare(strict_types=1);

use App\Enums\FoundationPanel;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\patch;
use function Pest\Laravel\post;
use function Pest\Laravel\put;
use function Pest\Laravel\withServerVariables;

it('keeps each throttled route on its own budget', function (): void {
    Storage::fake('local');
    actingAs(User::factory()->create());

    foreach (range(1, 7) as $attempt) {
        post(route('upload'), ['file' => UploadedFile::fake()->image('photo.jpg'), 'type' => 'image'])
            ->assertCreated();
    }

    post(route('password.confirm.store'), ['password' => 'password'])
        ->assertSessionHasNoErrors()
        ->assertStatus(302);
});

it('still throttles impersonation after five attempts a minute', function (): void {
    forgetPasswordConfirmation();
    actingAsAdmin();

    $target = User::factory()->create();
    $target->assignRole(makePanelRole('cashier', FoundationPanel::Admin, false, 10));

    foreach (range(1, 5) as $attempt) {
        post(route('impersonate.start', $target))->assertRedirect(route('password.confirm'));
    }

    post(route('impersonate.start', $target))->assertStatus(429);
});

it('throttles every route through a registered named limiter', function (): void {
    $offenders = collect(app('router')->getRoutes()->getRoutes())
        ->filter(fn (Route $route): bool => collect($route->gatherMiddleware())
            ->contains(fn (mixed $middleware): bool => is_string($middleware)
                && str_starts_with($middleware, 'throttle:')
                && RateLimiter::limiter(mb_substr($middleware, 9)) === null))
        ->map(fn (Route $route): string => implode('|', $route->methods()).' '.$route->uri())
        ->values()
        ->all();

    expect($offenders)->toBe([]);
});

it('keeps each route on the limiter and per-minute limit it had as an inline throttle', function (string $routeName, string $limiter, int $maxAttempts): void {
    $middleware = app('router')->getRoutes()->getByName($routeName)->gatherMiddleware();

    $limit = RateLimiter::limiter($limiter)(Request::create('/'));

    expect($middleware)->toContain('throttle:'.$limiter)
        ->and($limit->maxAttempts)->toBe($maxAttempts)
        ->and($limit->decaySeconds)->toBe(60);
})->with([
    'impersonate.start' => ['impersonate.start', 'impersonate', 5],
    'password.confirm.store' => ['password.confirm.store', 'password-check', 6],
    'password.email' => ['password.email', 'password-reset', 6],
    'password.store' => ['password.store', 'password-reset', 6],
    'customer.password.store' => ['customer.password.store', 'password-reset', 6],
    'profile.update' => ['profile.update', 'password-check', 6],
    'password.update' => ['password.update', 'password-check', 6],
    'upload' => ['upload', 'uploads', 60],
    'devices.register' => ['devices.register', 'devices', 30],
    'devices.heartbeat' => ['devices.heartbeat', 'device-heartbeat', 60],
    'inbox.index' => ['inbox.index', 'inbox', 120],
    'notifications.index' => ['notifications.index', 'inbox', 120],
    'admin.notifications.preview' => ['admin.notifications.preview', 'campaign-preview', 60],
    'admin.notifications.users' => ['admin.notifications.users', 'admin-lookups', 60],
    'admin.roles.search' => ['admin.roles.search', 'admin-lookups', 60],
    'admin.notifications.export' => ['admin.notifications.export', 'exports', 10],
    'admin.devices.export' => ['admin.devices.export', 'exports', 10],
    'admin.audits.export' => ['admin.audits.export', 'exports', 10],
    'drafts.store' => ['drafts.store', 'drafts', 60],
    'search.records' => ['search.records', 'search', 120],
]);

it('keys every limiter by name and by user or IP', function (): void {
    $user = User::factory()->make(['id' => 7]);
    $names = ['impersonate', 'password-reset', 'password-check', 'uploads', 'devices', 'device-heartbeat', 'inbox', 'exports', 'campaign-preview', 'admin-lookups', 'drafts', 'search'];

    $keyFor = fn (string $name, ?User $user, string $ip): string => RateLimiter::limiter($name)(
        tap(Request::create('/', server: ['REMOTE_ADDR' => $ip]), fn (Request $request) => $request->setUserResolver(fn (): ?User => $user))
    )->key;

    expect(collect($names)->map(fn (string $name): string => $keyFor($name, $user, '10.0.0.1'))->unique())->toHaveCount(count($names))
        ->and($keyFor('uploads', null, '10.0.0.1'))->not->toBe($keyFor('uploads', null, '10.0.0.2'))
        ->and($keyFor('uploads', $user, '10.0.0.1'))->not->toBe($keyFor('uploads', User::factory()->make(['id' => 8]), '10.0.0.1'));
});

it('shares one budget across the export routes', function (): void {
    actingAsAdmin();

    foreach (range(1, 10) as $attempt) {
        get(route('admin.devices.export'))->assertSuccessful();
    }

    foreach (['admin.devices.export', 'admin.audits.export', 'admin.notifications.export'] as $routeName) {
        get(route($routeName))->assertStatus(429);
    }
});

it('shares one budget between every route that checks the current password, apart from other routes', function (): void {
    actingAs(User::factory()->create());

    foreach (range(1, 6) as $attempt) {
        patch(route('profile.update'), [])->assertSessionHasErrors();
    }

    put(route('password.update'), [])->assertStatus(429);
    post(route('password.confirm.store'), ['password' => 'password'])->assertStatus(429);
    post(route('devices.register'), [])->assertSessionHasNoErrors()->assertStatus(422);
});

it('gives each signed-in user and each guest address a budget of their own', function (): void {
    config(['security.staff_password_reset' => true]);

    $first = User::factory()->create();

    actingAs($first);
    foreach (range(1, 6) as $attempt) {
        patch(route('profile.update'), [])->assertSessionHasErrors();
    }
    patch(route('profile.update'), [])->assertStatus(429);

    actingAs(User::factory()->create());
    patch(route('profile.update'), [])->assertSessionHasErrors()->assertStatus(302);

    auth()->logout();

    foreach (range(1, 6) as $attempt) {
        withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])->post(route('password.email'), ['email' => 'nobody@example.com'])
            ->assertStatus(302);
    }

    withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])->post(route('password.email'), ['email' => 'nobody@example.com'])
        ->assertStatus(429);
    withServerVariables(['REMOTE_ADDR' => '10.0.0.2'])->post(route('password.email'), ['email' => 'nobody@example.com'])
        ->assertStatus(302);
});
