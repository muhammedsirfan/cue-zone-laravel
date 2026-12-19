<?php

declare(strict_types=1);

use App\Models\User;
use App\Support\Mail\MailPreviews;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Route;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

it('sends a guest to the login page', function (): void {
    get(route('dev.mail-previews'))->assertRedirect(route('login'));
});

it('renders every mail with sample data for a signed-in user', function (string $key): void {
    actingAs(User::factory()->create());

    get(route('dev.mail-previews', ['mail' => $key, 'locale' => 'ar']))
        ->assertOk()
        ->assertSee('Plain text part');
})->with(array_keys(MailPreviews::labels()));

it('does not fail on a malformed mail or locale query', function (): void {
    actingAs(User::factory()->create());

    get(route('dev.mail-previews', ['mail' => ['x'], 'locale' => ['y']]))->assertOk();
});

it('registers no route outside local, staging and testing, so a guest gets a 404', function (): void {
    app()->detectEnvironment(fn (): string => 'production');
    Route::setRoutes(new RouteCollection);

    require base_path('routes/foundation/admin.php');
    Route::getRoutes()->refreshNameLookups();

    expect(Route::has('dev.mail-previews'))->toBeFalse();
    get('/dev/mail-previews')->assertNotFound();
});
