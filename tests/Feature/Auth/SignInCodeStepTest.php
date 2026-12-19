<?php

declare(strict_types=1);

use App\Enums\FoundationPanel;
use App\Enums\OtpChannelEnum;
use App\Enums\OtpPurposeEnum;
use App\Mail\OneTimeCodeMail;
use App\Models\OneTimeCode;
use App\Models\User;
use App\Support\Auth\SignInCodeStep;
use App\Support\Otp\OtpService;
use App\Support\Panels;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use OwenIt\Auditing\Models\Audit;
use Tests\Fixtures\Enums\LoginPanel;

beforeEach(function (): void {
    Mail::fake();
    config(['captcha.otp' => false]);
});

function passwordThenCodeUser(array $attributes = []): User
{
    return loginPanelUser(LoginPanel::PasswordThenCode, $attributes);
}

function signInWithPassword(User $user, array $extra = []): Illuminate\Testing\TestResponse
{
    return test()->post(route('login.store'), ['email' => $user->email, 'password' => 'password', ...$extra]);
}

function recallerFrom(Illuminate\Testing\TestResponse $response): ?string
{
    foreach ($response->headers->getCookies() as $cookie) {
        if ($cookie->getName() === Auth::guard('web')->getRecallerName() && $cookie->getValue() !== '') {
            return $cookie->getValue();
        }
    }

    return null;
}

it('holds a correct password on the code page without signing anyone in', function (): void {
    $user = passwordThenCodeUser();

    signInWithPassword($user)->assertRedirect(route('sign-in-code.show'));

    $this->assertGuest();
    expect(Audit::query()->where('event', 'auth.login')->count())->toBe(0);
    Mail::assertSent(OneTimeCodeMail::class, fn (OneTimeCodeMail $mail): bool => $mail->hasTo($user->email));
});

it('sends nothing when the password is wrong', function (): void {
    $user = passwordThenCodeUser();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong'])->assertSessionHasErrors('email');

    Mail::assertNothingSent();
    expect(OneTimeCode::query()->count())->toBe(0);
});

it('shows a pre-auth visitor nothing but a masked address', function (): void {
    $user = passwordThenCodeUser(['name' => 'Zed Zebra']);
    signInWithPassword($user);

    $response = $this->get(route('sign-in-code.show'))
        ->assertInertia(fn ($page) => $page->component('auth/sign-in-code')->where('email', OtpChannelEnum::Email->mask($user->email))->where('auth.user', null));

    expect($response->getContent())->not->toContain('Zed Zebra')->not->toContain($user->email);
});

it('gives a pre-auth visitor no panel page and no model-binding oracle', function (): void {
    $user = passwordThenCodeUser();
    $other = User::factory()->create();
    signInWithPassword($user);

    $real = $this->put(route('admin.users.update', $other->uuid), ['name' => 'x']);
    $missing = $this->put(route('admin.users.update', (string) Illuminate\Support\Str::uuid()), ['name' => 'x']);

    expect($real->status())->toBe($missing->status())->and($real->headers->get('Location'))->toBe($missing->headers->get('Location'));
    $real->assertRedirect(route('login'));
});

it('signs in after the right code, with a new session, and audits the login once', function (): void {
    $user = passwordThenCodeUser();
    signInWithPassword($user);
    $before = session()->getId();

    $this->post(route('sign-in-code.store'), ['code' => mailedCode()])->assertRedirect(route('profile.edit'));

    $this->assertAuthenticatedAs($user);
    $this->get(route('profile.edit'))->assertOk();
    expect(session()->getId())->not->toBe($before)
        ->and(session(SignInCodeStep::VERIFIED_KEY))->toBe($user->getKey())
        ->and(session(SignInCodeStep::PENDING_KEY))->toBeNull()
        ->and(Audit::query()->where('event', 'auth.login')->count())->toBe(1);
});

it('issues a remember cookie only after the code', function (): void {
    $user = passwordThenCodeUser();
    $first = signInWithPassword($user, ['remember' => true]);

    expect(recallerFrom($first))->toBeNull();
    expect(recallerFrom($this->post(route('sign-in-code.store'), ['code' => mailedCode()])))->not->toBeNull();
});

it('keeps a remember sign-in signed in across later requests in the new session', function (): void {
    $user = passwordThenCodeUser();
    signInWithPassword($user, ['remember' => true]);
    $cookie = recallerFrom($this->post(route('sign-in-code.store'), ['code' => mailedCode()]));
    expect($cookie)->not->toBeNull();

    Auth::forgetGuards();
    $this->flushSession();

    $this->withUnencryptedCookie(Auth::guard('web')->getRecallerName(), $cookie)->get(route('profile.edit'))->assertOk();
    $this->assertAuthenticatedAs($user);

    // The next request rides on the session alone.
    Auth::forgetGuards();
    $this->get(route('profile.edit'))->assertOk();
    $this->assertAuthenticatedAs($user);
});

it('issues no remember cookie unless it was asked for at the password step', function (): void {
    $user = passwordThenCodeUser();
    signInWithPassword($user);

    expect(recallerFrom($this->post(route('sign-in-code.store'), ['code' => mailedCode()])))->toBeNull();
});

it('keeps a wrong code on the code page and a visitor signed out', function (): void {
    $user = passwordThenCodeUser();
    signInWithPassword($user);

    $this->post(route('sign-in-code.store'), ['code' => '000000'])->assertSessionHasErrors(['code' => __('api.otp_invalid')]);

    $this->assertGuest();
    $this->get(route('sign-in-code.show'))->assertOk();
});

it('does not spend the code on a precognitive request', function (): void {
    $user = passwordThenCodeUser();
    signInWithPassword($user);
    $code = mailedCode();

    $this->post(route('sign-in-code.store'), ['code' => $code], ['Precognition' => 'true'])->assertNoContent();

    expect(OneTimeCode::query()->whereNull('consumed_at')->count())->toBe(1);
    $this->post(route('sign-in-code.store'), ['code' => $code])->assertRedirect(route('profile.edit'));
});

it('does not take a code issued for the code-only form or another purpose', function (): void {
    $user = passwordThenCodeUser();
    signInWithPassword($user);
    app(OtpService::class)->unlock(OtpChannelEnum::Email, $user->email);
    app(OtpService::class)->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Email, $user->email);

    $this->post(route('sign-in-code.store'), ['code' => mailedCode()])->assertSessionHasErrors('code');
    $this->assertGuest();
});

it('answers a resend inside the cooldown with a toast, not a new code', function (): void {
    $user = passwordThenCodeUser();
    signInWithPassword($user);

    $this->post(route('sign-in-code.resend'))->assertRedirect();

    Mail::assertSent(OneTimeCodeMail::class, 1);
});

it('refuses the code actions without a pending password step', function (): void {
    $this->post(route('sign-in-code.store'), ['code' => '123456'])->assertForbidden();
    $this->post(route('sign-in-code.resend'))->assertRedirect(route('login'));
    $this->get(route('sign-in-code.show'))->assertRedirect(route('login'));

    Mail::assertNothingSent();
});

it('lets no signed-in user mail themselves step codes, an impersonating admin included', function (): void {
    $user = passwordThenCodeUser();
    $admin = actingAsAdmin();

    $this->actingAs($user)->withSession([SignInCodeStep::VERIFIED_KEY => $user->getKey()])->post(route('sign-in-code.resend'))->assertRedirect();
    $this->actingAs($user)->withSession(['impersonated_by' => $admin->getKey()])->post(route('sign-in-code.resend'))->assertRedirect();
    $this->actingAs($admin)->post(route('sign-in-code.store'), ['code' => '123456'])->assertRedirect();

    Mail::assertNothingSent();
});

it('voids the password step after it expires', function (): void {
    $user = passwordThenCodeUser();
    signInWithPassword($user);

    $this->travel(16)->minutes();

    $this->get(route('sign-in-code.show'))->assertRedirect(route('login'));
    $this->post(route('sign-in-code.store'), ['code' => '123456'])->assertForbidden();
});

it('voids the password step when the account moves to another panel or is disabled', function (): void {
    $user = passwordThenCodeUser();
    signInWithPassword($user);
    $user->syncRoles([makePanelRole('plain', FoundationPanel::Admin, false, 1)]);

    $this->get(route('sign-in-code.show'))->assertRedirect(route('login'));

    $this->flushSession();
    $disabled = passwordThenCodeUser(['status' => App\Enums\StatusEnum::Disabled->value]);
    $this->withSession([SignInCodeStep::PENDING_KEY => ['id' => $disabled->getKey(), 'panel' => 'two-step', 'remember' => false, 'expires_at' => now()->addMinutes(5)->getTimestamp()]])
        ->get(route('sign-in-code.show'))->assertRedirect(route('login'));
});

it('signs out a session of a two-step user that never passed the code', function (): void {
    $user = passwordThenCodeUser();

    $this->actingAs($user)->get(route('profile.edit'))->assertRedirect(route('login'));
    $this->assertGuest();
    $this->actingAs($user)->getJson(route('profile.edit'))->assertUnauthorized();
});

it('lets a session that passed the code, and an impersonated one, through', function (): void {
    $user = passwordThenCodeUser();
    $admin = actingAsAdmin();

    $this->actingAs($user)->withSession([SignInCodeStep::VERIFIED_KEY => $user->getKey()])->get(route('profile.edit'))->assertOk();
    $this->actingAs($user)->withSession(['impersonated_by' => $admin->getKey()])->get(route('profile.edit'))->assertOk();
});

it('never asks a password-only user for a code', function (): void {
    $user = User::factory()->create();
    $user->assignRole(makePanelRole('plain', FoundationPanel::Admin, false, 1));

    signInWithPassword($user)->assertRedirect();

    $this->get(route('profile.edit'))->assertOk();
    Mail::assertNothingSent();
});

it('does not honour a remember cookie issued before the panel became two-step', function (): void {
    $user = User::factory()->create();
    $user->assignRole($plain = makePanelRole('plain', FoundationPanel::Admin, false, 1));
    $cookie = recallerFrom(signInWithPassword($user, ['remember' => true]));
    expect($cookie)->not->toBeNull();

    Panels::registerForTests(...LoginPanel::cases());
    $user->syncRoles([makePanelRole('two-step-member', LoginPanel::PasswordThenCode, false, 1)]);
    Auth::forgetGuards();
    $this->flushSession();

    $this->withUnencryptedCookie(Auth::guard('web')->getRecallerName(), $cookie)->get(route('profile.edit'))->assertRedirect(route('login'));
    $this->assertGuest();
});

it('rotates the remember token when a role changes', function (): void {
    $user = User::factory()->create(['remember_token' => 'old-token']);

    $user->assignRole(makePanelRole('plain', FoundationPanel::Admin, false, 1));

    expect($user->refresh()->remember_token)->not->toBe('old-token');
});

it('keeps the step code from using up the code-only form guesses and caps, and the other way round', function (): void {
    config(['security.otp.limits.cooldown_seconds' => 0, 'security.otp.limits.per_hour_any_source' => 2, 'security.otp.limits.per_hour' => 99]);
    $user = passwordThenCodeUser();
    $otp = app(OtpService::class);

    $otp->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Email, $user->email);
    $otp->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Email, $user->email);
    foreach (range(1, 10) as $ignored) {
        test()->from(route('login.code'))->post(route('login.code.verify'), ['email' => $user->email, 'code' => '000000']);
    }
    $locked = test()->from(route('login.code'))->post(route('login.code.verify'), ['email' => $user->email, 'code' => '000000']);
    $locked->assertSessionHasErrors(['code' => __('api.otp_locked')]);

    signInWithPassword($user)->assertRedirect(route('sign-in-code.show'));
    Mail::assertSent(OneTimeCodeMail::class, fn (OneTimeCodeMail $mail): bool => $mail->hasTo($user->email));

    $this->post(route('sign-in-code.store'), ['code' => mailedCode()])->assertRedirect(route('profile.edit'));
    $this->assertAuthenticatedAs($user);
});

it('refuses the right code once the password step has expired', function (): void {
    $user = passwordThenCodeUser();
    signInWithPassword($user);
    $code = mailedCode();

    $this->travel(16)->minutes();

    $this->post(route('sign-in-code.store'), ['code' => $code])->assertForbidden();
    $this->assertGuest();
    expect(Audit::query()->where('event', 'auth.login')->count())->toBe(0);
});

it('refuses the right code when the account is disabled while the step is pending', function (): void {
    $user = passwordThenCodeUser();
    signInWithPassword($user);
    $code = mailedCode();
    $user->forceFill(['status' => App\Enums\StatusEnum::Disabled->value])->save();

    $this->post(route('sign-in-code.store'), ['code' => $code])->assertStatus(403);
    $this->assertGuest();
    expect(Audit::query()->where('event', 'auth.login')->count())->toBe(0);
});

it('exposes no user id, email or role to a pre-auth visitor in the page props', function (): void {
    $user = passwordThenCodeUser();
    signInWithPassword($user);

    $content = $this->get(route('sign-in-code.show'))->getContent();

    expect($content)->not->toContain($user->uuid)->not->toContain($user->email)->not->toContain('two-step-member');
    $this->get(route('sign-in-code.show'))->assertInertia(fn ($page) => $page->where('auth.user', null)->where('auth.roles', []));
});

it('does not let ten wrong guesses at the code-only form lock the step code for the same email', function (): void {
    $user = passwordThenCodeUser();
    foreach (range(1, 10) as $ignored) {
        $this->from(route('login.code'))->post(route('login.code.verify'), ['email' => $user->email, 'code' => '000000']);
    }

    signInWithPassword($user)->assertRedirect(route('sign-in-code.show'));
    $this->post(route('sign-in-code.store'), ['code' => mailedCode()])->assertRedirect(route('profile.edit'));
    $this->assertAuthenticatedAs($user);
});
