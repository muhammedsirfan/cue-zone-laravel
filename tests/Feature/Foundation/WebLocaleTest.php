<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Notification as NotificationFacade;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Testing\AssertableInertia;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

test('a user with a listed locale gets that language and direction', function (): void {
    $user = User::factory()->withLocale('ar')->create();

    $this->actingAs($user)
        ->get(route('profile.edit'))
        ->assertSee('lang="ar"', false)
        ->assertSee('dir="rtl"', false)
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('direction', 'rtl')
            ->where('locale', 'ar')
            ->where('translations.ui.shell.settings', 'الإعدادات'));
});

test('the translations once prop is sent fresh after switching language', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user)->get(route('profile.edit'));

    $user->update(['locale' => 'ar']);

    $this->withHeaders([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) Inertia::getVersion(),
        'X-Inertia-Except-Once-Props' => 'translations.en',
    ])
        ->get(route('profile.edit'))
        ->assertOk()
        ->assertJsonPath('props.translations.ui.shell.settings', 'الإعدادات');
});

test('a locale that is not listed falls back to the app locale', function (): void {
    config(['app.locale' => 'en']);
    $user = User::factory()->withLocale('fr')->create();

    $this->actingAs($user)
        ->get(route('profile.edit'))
        ->assertSee('lang="en"', false)
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('direction', 'ltr'));
});

test('guests and users with no choice get the app locale', function (): void {
    config(['app.locale' => 'ar']);

    $this->get(route('login'))->assertSee('lang="ar"', false);

    $this->actingAs(User::factory()->create())
        ->get(route('profile.edit'))
        ->assertSee('lang="ar"', false);
});

test('one request language does not leak into the next', function (): void {
    config(['app.locale' => 'en']);

    $this->actingAs(User::factory()->withLocale('ar')->create())->get(route('profile.edit'));

    expect(config('app.locale'))->toBe('en')
        ->and(app()->getLocale())->toBe('en');

    auth()->logout();
    $this->get(route('login'))->assertSee('lang="en"', false);
});

test('mail and notifications follow the user locale, or the app default', function (): void {
    $arabic = User::factory()->withLocale('ar')->make();

    expect($arabic)->toBeInstanceOf(HasLocalePreference::class)
        ->and($arabic->preferredLocale())->toBe('ar')
        ->and(User::factory()->make()->preferredLocale())->toBe('en')
        ->and(User::factory()->withLocale('fr')->make()->preferredLocale())->toBe('en');
});

test('a notification to a user with no choice is not written in the request language', function (): void {
    NotificationFacade::fake();
    $sender = User::factory()->withLocale('ar')->create();
    $recipient = User::factory()->create();

    $notification = new class extends Notification
    {
        public function via(): array
        {
            return ['database'];
        }
    };

    Route::middleware('web')->get('/_locale-probe', function () use ($recipient, $notification): string {
        expect(app()->getLocale())->toBe('ar');
        $recipient->notify($notification);

        return 'ok';
    });

    $this->actingAs($sender)->get('/_locale-probe')->assertOk();

    NotificationFacade::assertSentTo($recipient, $notification::class, fn ($sent, $channels, $notifiable, $locale): bool => $locale === 'en');
});

test('a binding 404 renders in the user language', function (): void {
    $user = User::factory()->superAdmin()->withLocale('ar')->create();

    $seen = null;
    app(ExceptionHandler::class)->renderable(function (NotFoundHttpException $e) use (&$seen): void {
        $seen = app()->getLocale();
    });

    $this->actingAs($user)->get(route('admin.roles.edit', 'no-such-role'))->assertNotFound();

    expect($seen)->toBe('ar');
});

test('the shipped locale is one of the listed locales', function (): void {
    expect(config('app.locales'))->toContain(config('app.locale'));
});

test('APP_LOCALES is trimmed and ignores empty entries', function (): void {
    putenv('APP_LOCALES= en , ar ,');

    try {
        $app = require config_path('app.php');
    } finally {
        putenv('APP_LOCALES');
    }

    expect($app['locales'])->toBe(['en', 'ar']);
});

test('changing the locale writes no audit and a user create records none', function (): void {
    config(['audit.console' => true, 'audit.enabled' => true]);
    $user = User::factory()->withLocale('ar')->create();

    expect(OwenIt\Auditing\Models\Audit::query()->latest('id')->first()->new_values)->not->toHaveKey('locale');

    $user->update(['locale' => 'en', 'name' => 'Renamed']);

    $audit = OwenIt\Auditing\Models\Audit::query()->where('event', 'updated')->latest('id')->first();

    expect($audit->new_values)->toHaveKey('name')->not->toHaveKey('locale')
        ->and($audit->old_values)->not->toHaveKey('locale');
});

test('preferredLocale falls back to the app default, not the active locale', function (): void {
    config(['app.default_locale' => 'en', 'app.locale' => 'ar']);

    expect(User::factory()->make()->preferredLocale())->toBe('en');
});

test('the web user locale does not reach the mobile api', function (): void {
    config(['mobile.locales' => ['en', 'ar'], 'app.locale' => 'en', 'app.fallback_locale' => 'en']);
    Route::middleware('api')->get('api/v1/_probe/web-locale', fn () => response()->json(['locale' => app()->getLocale()]));

    $this->actingAs(User::factory()->withLocale('ar')->create())
        ->getJson('/api/v1/_probe/web-locale')
        ->assertOk()
        ->assertJsonPath('locale', 'en');
});

test('an underscore locale resolves its direction and an html lang tag', function (): void {
    config(['app.locales' => ['en', 'ar_SA'], 'app.locale' => 'en']);
    $user = User::factory()->withLocale('ar_SA')->create();

    $this->actingAs($user)
        ->get(route('profile.edit'))
        ->assertSee('lang="ar-SA"', false)
        ->assertSee('dir="rtl"', false);
});
