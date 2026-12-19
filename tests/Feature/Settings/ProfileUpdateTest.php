<?php

declare(strict_types=1);

use App\Models\User;

test('profile page is displayed', function (): void {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->get(route('profile.edit'));

    $response->assertOk();
});

test('profile information can be updated', function (): void {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'current_password' => 'password',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    $user->refresh();

    expect($user->name)->toBe('Test User');
    expect($user->email)->toBe('test@example.com');
    expect($user->email_verified_at)->toBeNull();
});

test('a name-only update needs no password', function (): void {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => 'Renamed Only',
            'email' => $user->email,
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    $user->refresh();

    expect($user->name)->toBe('Renamed Only');
    expect($user->email_verified_at)->not->toBeNull();
});

test('an email change without the current password is rejected', function (): void {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->from(route('profile.edit'))
        ->patch(route('profile.update'), [
            'name' => 'Test User',
            'email' => 'new@example.com',
        ]);

    $response
        ->assertSessionHasErrors('current_password')
        ->assertRedirect(route('profile.edit'));

    $user->refresh();

    expect($user->email)->toBe($user->getOriginal('email'));
    expect($user->email_verified_at)->not->toBeNull();
});

test('an email change with the wrong current password is rejected', function (): void {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->from(route('profile.edit'))
        ->patch(route('profile.update'), [
            'name' => 'Test User',
            'email' => 'new@example.com',
            'current_password' => 'wrong-password',
        ]);

    $response
        ->assertSessionHasErrors('current_password')
        ->assertRedirect(route('profile.edit'));

    $user->refresh();

    expect($user->email)->toBe($user->getOriginal('email'));
    expect($user->email_verified_at)->not->toBeNull();
});

test('email verification status is unchanged when the email address is unchanged', function (): void {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => 'Test User',
            'email' => $user->email,
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    expect($user->refresh()->email_verified_at)->not->toBeNull();
});

test('the current password never reaches the stored credentials', function (): void {
    $user = User::factory()->create();
    $hash = $user->password;

    $this
        ->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'current_password' => 'password',
        ])
        ->assertSessionHasNoErrors();

    expect($user->refresh()->password)->toBe($hash);
});

test('guessing the current password through an email change is throttled', function (): void {
    $user = User::factory()->create();

    foreach (range(1, 6) as $ignored) {
        $this->actingAs($user)->patch(route('profile.update'), [
            'name' => 'Test User',
            'email' => 'new@example.com',
            'current_password' => 'wrong-password',
        ]);
    }

    $this->actingAs($user)->patch(route('profile.update'), [
        'name' => 'Test User',
        'email' => 'new@example.com',
        'current_password' => 'wrong-password',
    ])->assertTooManyRequests();
});

test('a listed locale can be chosen and cleared', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->patch(route('profile.update'), ['name' => $user->name, 'email' => $user->email, 'locale' => 'ar'])
        ->assertSessionHasNoErrors();

    expect($user->refresh()->locale)->toBe('ar');

    $this->actingAs($user)
        ->patch(route('profile.update'), ['name' => $user->name, 'email' => $user->email, 'locale' => null])
        ->assertSessionHasNoErrors();

    expect($user->refresh()->locale)->toBeNull();
});

test('saving without a locale leaves the choice alone, and an empty one clears it', function (): void {
    $user = User::factory()->withLocale('ar')->create();

    $this->actingAs($user)
        ->patch(route('profile.update'), ['name' => 'Renamed', 'email' => $user->email])
        ->assertSessionHasNoErrors();

    expect($user->refresh()->locale)->toBe('ar');

    $this->actingAs($user)
        ->patch(route('profile.update'), ['name' => 'Renamed', 'email' => $user->email, 'locale' => ''])
        ->assertSessionHasNoErrors();

    expect($user->refresh()->locale)->toBeNull();
});

test('a user who never chose stays on the default after a name-only save', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->patch(route('profile.update'), ['name' => 'Renamed', 'email' => $user->email, 'locale' => ''])
        ->assertSessionHasNoErrors();

    expect($user->refresh()->locale)->toBeNull();
});

test('a locale that is not listed is refused', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->patch(route('profile.update'), ['name' => $user->name, 'email' => $user->email, 'locale' => 'fr'])
        ->assertSessionHasErrors('locale');

    expect($user->refresh()->locale)->toBeNull();
});
