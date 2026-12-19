<?php

declare(strict_types=1);

use App\Enums\StatusEnum;
use App\Models\User;

// The worked example for an authenticated browser test. The data has to be
// COMMITTED before the browser asks for the page, which is why this suite uses
// DatabaseTruncation rather than RefreshDatabase — see tests/Pest.php.

it('signs a user in through the real login form', function (): void {
    $user = User::factory()->create([
        'email' => 'browser@example.test',
        'password' => 'password',
        'status' => StatusEnum::Enabled->value,
    ]);

    // Asserts on a page only an authenticated user reaches. `assertNoJavaScriptErrors`
    // alone would pass just as happily on a failed login.
    visit('/login')
        ->fill('email', $user->email)
        ->fill('password', 'password')
        ->press('Log in')
        ->assertSee('Profile information')
        ->assertNoJavaScriptErrors();
})->group('browser');

it('keeps a wrong password on the login page', function (): void {
    $user = User::factory()->create([
        'email' => 'wrongpass@example.test',
        'password' => 'password',
        'status' => StatusEnum::Enabled->value,
    ]);

    visit('/login')
        ->fill('email', $user->email)
        ->fill('password', 'not-the-password')
        ->press('Log in')
        ->assertDontSee('Profile information');
})->group('browser');

it('asks for the CAPTCHA after three failures and signs in once it is answered', function (): void {
    config(['captcha.staff' => true, 'captcha.driver' => 'fake', 'captcha.after_failures' => 3]);
    $user = User::factory()->create([
        'email' => 'captcha@example.test',
        'password' => 'password',
        'status' => StatusEnum::Enabled->value,
    ]);

    $page = visit('/login')->fill('email', $user->email);

    foreach (range(1, 3) as $ignored) {
        $page->fill('password', 'not-the-password')->press('Log in');
    }

    $page->assertSee('Verification')
        ->fill('password', 'password')
        ->fill('captcha_token', 'pass')
        ->press('Log in')
        ->assertSee('Profile information')
        ->assertNoJavaScriptErrors();
})->group('browser');
