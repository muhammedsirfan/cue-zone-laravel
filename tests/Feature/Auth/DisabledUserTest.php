<?php

declare(strict_types=1);

use App\Enums\FoundationPanel;
use App\Enums\StatusEnum;
use App\Models\User;

use function Pest\Laravel\actingAs;

function disabledUser(): User
{
    $user = User::factory()->create(['status' => StatusEnum::Disabled->value]);
    $user->assignRole(makePanelRole('member', FoundationPanel::Admin, false, 10));

    return $user;
}

it('rejects a disabled user at login', function (): void {
    $user = disabledUser();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertSessionHasErrors('email');

    expect(auth()->check())->toBeFalse();
});

it('does not disclose that the account exists but is disabled', function (): void {
    $user = disabledUser();

    $response = $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

    // Same generic message as a wrong password, so the form is not an oracle.
    $response->assertSessionHasErrors(['email' => __('auth.failed')]);
});

it('still lets an active user log in', function (): void {
    $user = User::factory()->create(['status' => StatusEnum::Enabled->value]);
    $user->assignRole(makePanelRole('member', FoundationPanel::Admin, false, 10));

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertSessionHasNoErrors();

    expect(auth()->check())->toBeTrue();
});

it('evicts a session whose user is disabled mid-session', function (): void {
    $user = User::factory()->create(['status' => StatusEnum::Enabled->value]);
    $user->assignRole(makePanelRole('member', FoundationPanel::Admin, false, 10));

    actingAs($user);

    $this->get(route('admin.dashboard'))->assertOk();

    $user->update(['status' => StatusEnum::Disabled->value]);

    $this->get(route('admin.dashboard'))->assertRedirect(route('login'));

    expect(auth()->check())->toBeFalse();
});
