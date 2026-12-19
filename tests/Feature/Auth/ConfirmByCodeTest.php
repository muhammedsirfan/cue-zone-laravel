<?php

declare(strict_types=1);

use App\Enums\FoundationPanel;
use App\Enums\OtpChannelEnum;
use App\Enums\OtpPurposeEnum;
use App\Mail\OneTimeCodeMail;
use App\Models\OneTimeCode;
use App\Models\User;
use App\Support\Otp\OtpService;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\Fixtures\Enums\LoginPanel;

/*
 * A user whose panel has no password confirms a sensitive action with an
 * emailed code of its own purpose.
 */
beforeEach(function (): void {
    Mail::fake();
    forgetPasswordConfirmation();
});

function codeOnlyUser(array $attributes = []): User
{
    $user = loginPanelUser(LoginPanel::CodeOnly, $attributes);
    test()->actingAs($user);

    return $user;
}

it('shows a password-less user the code form with a masked address', function (): void {
    $user = codeOnlyUser();

    $this->get(route('password.confirm'))->assertInertia(fn ($page) => $page
        ->component('auth/confirm-password')
        ->where('mode', 'code')
        ->where('email', OtpChannelEnum::Email->mask($user->email)));
});

it('shows a password user the password form', function (): void {
    $user = User::factory()->create();
    $user->assignRole(makePanelRole('plain', FoundationPanel::Admin, false, 1));

    $this->actingAs($user)->get(route('password.confirm'))->assertInertia(fn ($page) => $page->where('mode', 'password'));
});

it('tells the step-up dialog which way to confirm', function (): void {
    codeOnlyUser();

    $this->post(route('impersonate.start', User::factory()->create()), [], ['X-Inertia' => 'true'])->assertStatus(423)->assertJsonPath('mode', 'code');
});

it('tells a password user to confirm with the password', function (): void {
    $user = User::factory()->create();
    $user->assignRole(makePanelRole('plain', FoundationPanel::Admin, false, 1));

    $this->actingAs($user)->post(route('impersonate.start', User::factory()->create()), [], ['X-Inertia' => 'true'])->assertStatus(423)->assertJsonPath('mode', 'password');
});

it('mails a code of its own purpose and confirms with it', function (): void {
    $user = codeOnlyUser();

    $this->postJson(route('password.confirm.code'))->assertNoContent();
    Mail::assertSent(OneTimeCodeMail::class, fn (OneTimeCodeMail $mail): bool => $mail->hasTo($user->email));
    expect(OneTimeCode::query()->sole()->purpose)->toBe(OtpPurposeEnum::ConfirmAction->value);

    $this->postJson(route('password.confirm.store'), ['code' => mailedCode()])->assertNoContent();

    expect(session()->has('auth.password_confirmed_at'))->toBeTrue();
});

it('lets the confirmed session through the guarded routes', function (): void {
    codeOnlyUser();
    $this->postJson(route('password.confirm.code'));

    $this->postJson(route('password.confirm.store'), ['code' => mailedCode()])->assertNoContent();

    $response = $this->post(route('admin.roles.store'), ['name' => 'Nope', 'level' => 10, 'permissions' => []]);

    expect($response->headers->get('Location'))->not->toBe(route('password.confirm'));
});

it('refuses a wrong code and a code from another purpose', function (): void {
    $user = codeOnlyUser();
    $this->postJson(route('password.confirm.code'));

    $this->postJson(route('password.confirm.store'), ['code' => '000000'])->assertUnprocessable()->assertJsonValidationErrors('code');

    app(OtpService::class)->unlock(OtpChannelEnum::Email, $user->email);
    app(OtpService::class)->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Email, $user->email);
    $this->postJson(route('password.confirm.store'), ['code' => mailedCode()])->assertUnprocessable();

    expect(session()->has('auth.password_confirmed_at'))->toBeFalse();
});

it('does not confirm a password-less user with a stale password hash', function (): void {
    codeOnlyUser(['password' => Hash::make('stale-password')]);

    $this->postJson(route('password.confirm.store'), ['password' => 'stale-password'])->assertUnprocessable();

    expect(session()->has('auth.password_confirmed_at'))->toBeFalse();
});

it('still confirms a password user with the password and refuses a code', function (): void {
    $user = User::factory()->create();
    $user->assignRole(makePanelRole('plain', FoundationPanel::Admin, false, 1));
    $this->actingAs($user);

    $this->postJson(route('password.confirm.code'))->assertForbidden();
    $this->postJson(route('password.confirm.store'), ['password' => 'password'])->assertNoContent();
});
