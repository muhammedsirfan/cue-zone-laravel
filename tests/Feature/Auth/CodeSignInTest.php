<?php

declare(strict_types=1);

use App\Contracts\CaptchaVerifier;
use App\Enums\FoundationPanel;
use App\Enums\OtpChannelEnum;
use App\Enums\OtpPurposeEnum;
use App\Enums\StatusEnum;
use App\Jobs\SendOneTimeCodeEmail;
use App\Mail\OneTimeCodeMail;
use App\Models\OneTimeCode;
use App\Models\User;
use App\Support\Otp\OtpService;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\Fixtures\Enums\LoginPanel;

beforeEach(function (): void {
    Mail::fake();
    config(['captcha.otp' => false]);
});

function requestCode(string $email, array $extra = []): Illuminate\Testing\TestResponse
{
    return test()->from(route('login.code'))->post(route('login.code.send'), ['email' => $email, ...$extra]);
}

function enterCode(string $email, string $code, array $extra = []): Illuminate\Testing\TestResponse
{
    return test()->from(route('login.code'))->post(route('login.code.verify'), ['email' => $email, 'code' => $code, ...$extra]);
}

it('shows the email step, then the code step once a code was requested', function (): void {
    $user = loginPanelUser(LoginPanel::CodeOnly);

    $this->get(route('login.code'))->assertInertia(fn ($page) => $page->component('auth/login-code')->where('email', null));

    requestCode($user->email)->assertRedirect(route('login.code'));

    $this->get(route('login.code'))->assertInertia(fn ($page) => $page->where('email', $user->email)->has('resendAvailableAt'));
    $this->get(route('login.code', ['change' => 1]))->assertInertia(fn ($page) => $page->where('email', null));
});

it('signs a code-only user in with the mailed code and starts a new session', function (): void {
    $user = loginPanelUser(LoginPanel::CodeOnly);
    requestCode($user->email)->assertSessionHasNoErrors();
    $before = session()->getId();

    Mail::assertSent(OneTimeCodeMail::class, fn (OneTimeCodeMail $mail): bool => $mail->hasTo($user->email));

    enterCode($user->email, mailedCode())->assertRedirect(route('profile.edit'));

    $this->assertAuthenticatedAs($user);
    expect(session()->getId())->not->toBe($before);
});

it('queues remember-me only when asked', function (): void {
    $user = loginPanelUser(LoginPanel::CodeOnly);
    requestCode($user->email);

    enterCode($user->email, mailedCode(), ['remember' => true])->assertCookie(Auth::guard()->getRecallerName());
});

it('burns a code on first use', function (): void {
    $user = loginPanelUser(LoginPanel::CodeOnly);
    requestCode($user->email);
    $code = mailedCode();

    enterCode($user->email, $code)->assertSessionHasNoErrors();
    auth()->logout();

    enterCode($user->email, $code)->assertSessionHasErrors(['code' => __('api.otp_invalid')]);
    $this->assertGuest();
});

it('does not accept a code issued for another purpose', function (): void {
    $user = loginPanelUser(LoginPanel::CodeOnly);
    app(OtpService::class)->send(OtpPurposeEnum::Verify, OtpChannelEnum::Email, $user->email);

    enterCode($user->email, mailedCode())->assertSessionHasErrors('code');
    $this->assertGuest();
});

it('does not let a sign-in code stand for another purpose', function (): void {
    $user = loginPanelUser(LoginPanel::CodeOnly);
    requestCode($user->email);

    expect(app(OtpService::class)->verify(OtpPurposeEnum::Verify, OtpChannelEnum::Email, $user->email, mailedCode())->verified())->toBeFalse();
});

it('mails nothing to an unknown, disabled or password-panel address, and answers as for a real one', function (): void {
    $real = loginPanelUser(LoginPanel::CodeOnly);
    $disabled = loginPanelUser(LoginPanel::CodeOnly, ['status' => StatusEnum::Disabled->value]);
    $password = User::factory()->create();
    $password->assignRole(makePanelRole('plain', FoundationPanel::Admin, false, 1));

    $answers = [];
    foreach ([$real->email, 'ghost@example.com', $disabled->email, $password->email] as $email) {
        $this->flushSession();
        $response = requestCode($email);
        $answers[] = [$response->status(), $response->headers->get('Location'), session('errors')?->all(), session('login_code.email')];
    }

    expect(collect($answers)->map(fn (array $answer): array => [$answer[0], $answer[1], $answer[2]])->unique()->count())->toBe(1)
        ->and(OneTimeCode::query()->count())->toBe(4);
    Mail::assertSent(OneTimeCodeMail::class, 1);
});

it('queues the same job for a real and an unknown address', function (): void {
    Queue::fake();
    $real = loginPanelUser(LoginPanel::CodeOnly);

    requestCode($real->email);
    requestCode('ghost@example.com');

    Queue::assertPushed(SendOneTimeCodeEmail::class, 2);
    Queue::assertPushed(SendOneTimeCodeEmail::class, fn (SendOneTimeCodeEmail $job): bool => $job->destination === 'ghost@example.com' && ! $job->deliver);
});

it('holds a second request inside the cooldown the same for real and unknown addresses', function (): void {
    $real = loginPanelUser(LoginPanel::CodeOnly);

    foreach ([$real->email, 'ghost@example.com'] as $email) {
        requestCode($email)->assertSessionHasNoErrors();
        requestCode($email)->assertSessionHasErrors(['email' => __('api.otp_resend_too_soon')]);
    }
});

it('answers a wrong code the same for real and unknown addresses', function (): void {
    $real = loginPanelUser(LoginPanel::CodeOnly);
    requestCode($real->email);
    requestCode('ghost@example.com');

    foreach ([$real->email, 'ghost@example.com'] as $email) {
        enterCode($email, '000000')->assertSessionHasErrors(['code' => __('api.otp_invalid')]);
    }
    $this->assertGuest();
});

it('locks a code after too many wrong guesses, real address or not', function (): void {
    $real = loginPanelUser(LoginPanel::CodeOnly);
    requestCode($real->email);
    $code = mailedCode();
    requestCode('ghost@example.com');

    foreach ([$real->email, 'ghost@example.com'] as $email) {
        foreach (range(1, 5) as $ignored) {
            enterCode($email, '000000');
        }

        enterCode($email, $email === $real->email ? $code : '000000')->assertSessionHasErrors(['code' => __('api.otp_locked')]);
    }
    $this->assertGuest();
});

it('refuses a verified code for an account that cannot sign in this way', function (): void {
    $password = User::factory()->create();
    $password->assignRole(makePanelRole('plain', FoundationPanel::Admin, false, 1));
    app(OtpService::class)->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Email, $password->email);

    enterCode($password->email, mailedCode())->assertSessionHasErrors(['code' => __('api.otp_invalid')]);
    $this->assertGuest();
});

it('asks for a CAPTCHA after repeated requests, whichever address is asked about', function (): void {
    config(['captcha.otp' => true, 'captcha.driver' => 'fake', 'captcha.otp_after_requests' => 2]);
    app()->forgetInstance(CaptchaVerifier::class);
    $real = loginPanelUser(LoginPanel::CodeOnly);

    requestCode($real->email);
    requestCode('ghost-one@example.com');

    requestCode('ghost-two@example.com')->assertSessionHasErrors(['captcha']);
    requestCode($real->email)->assertSessionHasErrors(['captcha']);
    requestCode('ghost-three@example.com', ['captcha_token' => 'pass'])->assertSessionHasNoErrors();
});

it('rejects an invalid email', function (): void {
    requestCode('not-an-email')->assertSessionHasErrors('email');
});
