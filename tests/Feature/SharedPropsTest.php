<?php

declare(strict_types=1);

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Testing\AssertableInertia;

/**
 * Headers for a hand-rolled Inertia XHR request.
 *
 * The asset version has to match or Inertia answers 409 instead of a page, and
 * the middleware only resolves that version while handling a request — so
 * callers must make one normal visit first.
 *
 * Responses to these are JSON, not a view, so they are asserted with
 * `assertJsonPath` rather than `assertInertia` (which reads the `page` view
 * data of a full HTML render).
 *
 * @param  array<string, string>  $extra
 * @return array<string, string>
 */
function inertiaHeaders(array $extra = []): array
{
    return [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) Inertia::getVersion(),
        ...$extra,
    ];
}

test('static datatable config is shared once and skipped once the client has it', function (): void {
    actingAsAdmin();

    $this->get(route('admin.dashboard'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->has('datatable.perPage'));

    // The client reports what it already holds; the server then leaves it out.
    $this->withHeaders(inertiaHeaders(['X-Inertia-Except-Once-Props' => 'datatable']))
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertJsonMissingPath('props.datatable');
});

test('a partial reload skips the auth props it never sends', function (): void {
    actingAsAdmin();

    // Prime the asset version resolver with one normal visit.
    $this->get(route('admin.devices.index'));

    $this->withHeaders(inertiaHeaders([
        'X-Inertia-Partial-Data' => 'devices',
        'X-Inertia-Partial-Component' => 'admin/devices/index',
    ]))
        ->get(route('admin.devices.index'))
        ->assertOk()
        ->assertJsonStructure(['props' => ['devices']])
        ->assertJsonMissingPath('props.auth');
});

test('the costly auth props are lazy so filtered requests never resolve them', function (): void {
    $user = actingAsAdmin();

    $request = Request::create(route('admin.dashboard'));
    $request->setUserResolver(fn (): User => $user);

    $auth = app(HandleInertiaRequests::class)->share($request)['auth'];

    // Inertia skips closures for props it filters out of a partial response.
    // Building these eagerly would run the queries regardless, which is exactly
    // the regression this guards against.
    expect($auth['user'])->toBeInstanceOf(Closure::class)
        ->and($auth['permissions'])->toBeInstanceOf(Closure::class)
        ->and($auth['roles'])->toBeInstanceOf(Closure::class)
        ->and($auth['panel'])->toBeInstanceOf(Closure::class);

    // …and they still produce the right values when they are resolved.
    expect($auth['user']()['id'])->toBe($user->id)
        ->and($auth['permissions']())->not->toBeEmpty()
        ->and($auth['panel']())->toBe('admin');
});

test('a full visit still carries the auth props the frontend depends on', function (): void {
    $user = actingAsAdmin();

    $this->get(route('admin.dashboard'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('auth.user.id', $user->id)
            ->has('auth.permissions')
            ->has('auth.roles')
            ->where('auth.panel', 'admin'));
});

test('the document direction follows the locale', function (string $locale, string $direction): void {
    config(['app.locale' => $locale]);
    actingAsAdmin();

    $this->get(route('admin.dashboard'))
        ->assertSee('lang="'.$locale.'"', false)
        ->assertSee('dir="'.$direction.'"', false)
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('direction', $direction));
})->with([
    'arabic' => ['ar', 'rtl'],
    'english' => ['en', 'ltr'],
]);

test('the translations prop carries the catalogue for the active locale', function (string $locale, string $settings): void {
    config(['app.locale' => $locale]);
    actingAsAdmin();

    $this->get(route('admin.dashboard'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('translations.ui.shell.settings', $settings));
})->with([
    'english' => ['en', 'Settings'],
    'arabic' => ['ar', 'الإعدادات'],
]);

test('a key missing from the active locale falls back to English', function (): void {
    config(['app.locale' => 'ar']);
    app('translator')->addLines(['ui.shell.only_en' => 'Only English'], 'en');
    actingAsAdmin();

    $this->get(route('admin.dashboard'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('translations.ui.shell.only_en', 'Only English')
            ->where('translations.ui.shell.settings', 'الإعدادات'));
});

test('translations are skipped only when the client already holds that locale', function (): void {
    config(['app.locale' => 'en']);
    actingAsAdmin();
    $this->get(route('admin.dashboard'));

    $this->withHeaders(inertiaHeaders(['X-Inertia-Except-Once-Props' => 'translations.en']))
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertJsonMissingPath('props.translations');

    config(['app.locale' => 'ar']);

    $this->withHeaders(inertiaHeaders(['X-Inertia-Except-Once-Props' => 'translations.en']))
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertJsonPath('props.translations.ui.shell.settings', 'الإعدادات');
});

test('framework validation messages still resolve', function (): void {
    expect(__('validation.required', ['attribute' => 'name']))->toBe('The name field is required.');
});
