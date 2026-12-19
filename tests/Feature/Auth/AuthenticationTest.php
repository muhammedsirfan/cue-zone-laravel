<?php

declare(strict_types=1);

use App\Enums\FoundationPanel;
use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;

test('login screen can be rendered', function (): void {
    $response = $this->get(route('login'));

    $response->assertStatus(200);
});

test('users can authenticate and land on their panel home', function (): void {
    $user = User::factory()->create();
    $user->assignRole(makePanelRole('admin', FoundationPanel::Admin, true));

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('admin.dashboard', absolute: false));
});

test('users can not authenticate with invalid password', function (): void {
    $user = User::factory()->create();

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'wrong-password',
    ]);

    $this->assertGuest();
});

test('users can logout', function (): void {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post(route('logout'));

    $this->assertGuest();
    $response->assertRedirect(route('home'));
});

test('users are rate limited', function (): void {
    $user = User::factory()->create();

    RateLimiter::increment(implode('|', [$user->email, '127.0.0.1']), amount: 10);

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'wrong-password',
    ]);

    $response->assertSessionHasErrors('email');

    $errors = session('errors');

    $this->assertStringContainsString('Too many login attempts', $errors->first('email'));
});

test('one address can not spray twenty-one different emails', function (): void {
    // The route's own `throttle:login` ceiling is 20 a minute too; this is about the lockout counter.
    $this->withoutMiddleware(Illuminate\Routing\Middleware\ThrottleRequests::class);

    foreach (range(1, 20) as $attempt) {
        $this->post(route('login.store'), [
            'email' => "sprayed-{$attempt}@example.com",
            'password' => 'wrong-password',
        ])->assertSessionHasErrors('email');
    }

    $this->post(route('login.store'), [
        'email' => 'sprayed-21@example.com',
        'password' => 'wrong-password',
    ])->assertSessionHasErrors('email');

    expect(session('errors')->first('email'))->toContain('Too many login attempts');
});

test('a successful login clears the email counter but not the per-IP one', function (): void {
    $user = User::factory()->create();
    $user->assignRole(makePanelRole('admin', FoundationPanel::Admin, true));

    foreach (range(1, 4) as $ignored) {
        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);
    }

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect(route('admin.dashboard', absolute: false));

    expect(RateLimiter::attempts($user->email.'|127.0.0.1'))->toBe(0)
        ->and(RateLimiter::attempts('ip|127.0.0.1'))->toBe(4);
});
