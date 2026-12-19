<?php

declare(strict_types=1);

namespace App\Http\Requests\Concerns;

use App\Http\Requests\BaseFormRequest;
use App\Support\Captcha\CaptchaGate;
use App\Support\Captcha\CaptchaSettings;
use App\Support\Captcha\CaptchaVerdict;
use App\Support\Captcha\ClientAddress;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\UserProvider;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The credential check and its `email|ip` plus per-IP lockouts, shared by the staff web login
 * and the customer API login so the two cannot drift apart.
 *
 * Validating by hand instead of through `Auth::attempt()` is deliberate: an API
 * login must not create a session. It also means the `Failed` event has to be
 * dispatched here, or failed logins would never reach the audit trail.
 *
 * @phpstan-require-extends BaseFormRequest
 */
trait ThrottlesLogins
{
    abstract protected function credentialProvider(): UserProvider;

    /** A disabled account must fail exactly like a wrong password. */
    abstract protected function isEnabled(Authenticatable $user): bool;

    abstract protected function guardName(): string;

    /** {@see CaptchaSettings::STAFF} or {@see CaptchaSettings::CUSTOMER}. */
    abstract protected function captchaPopulation(): string;

    /**
     * Refuse a missing, wrong or expired CAPTCHA answer in the shape this
     * surface answers errors in.
     */
    abstract protected function refuseCaptcha(CaptchaVerdict $verdict): never;

    /**
     * The failure that makes the next attempt need a CAPTCHA says so: the web
     * form gets the credentials error plus a `captcha` one, the API a coded error.
     */
    abstract protected function failWithCaptchaRequired(): never;

    public function throttleKey(): string
    {
        return $this->throttleKeyPrefix().$this->string('email')
            ->lower()
            ->append('|'.ClientAddress::key($this->ip()))
            ->transliterate()
            ->value();
    }

    /**
     * Whether this account may sign in with a password at all; the default is
     * every account that exists. It is asked for an unknown email too (`null`),
     * so an implementation that reads the database does the same reads for both
     * and the number of queries does not tell them apart.
     */
    protected function acceptsPassword(?Authenticatable $user): bool
    {
        return $user instanceof Authenticatable;
    }

    /**
     * A second, per-IP ceiling. Keying the lockout on `email|ip` alone lets one
     * address spray a hundred addresses and never be locked out itself.
     */
    protected function ipThrottleKey(): string
    {
        return $this->throttleKeyPrefix().'ip|'.ClientAddress::key($this->ip());
    }

    /**
     * Keeps one population's failures from locking out the other when a staff
     * user and a customer share an address.
     */
    protected function throttleKeyPrefix(): string
    {
        return '';
    }

    /**
     * Validate the request's credentials and return the account without logging
     * it in.
     *
     * Every counter is raised before anything is checked, and a request that gets
     * through gives its slot back on success: a parallel burst then sees itself in
     * the counts instead of every request passing a check made before any of them
     * had been counted.
     *
     * @throws ValidationException
     */
    protected function authenticateCredentials(): Authenticatable
    {
        $this->countAttempt();
        $this->ensureIsNotRateLimited();
        $this->ensureCaptchaPassed();

        $provider = $this->credentialProvider();
        $user = $provider->retrieveByCredentials($this->only('email'));

        $accepts = $this->acceptsPassword($user);

        // An unknown email, an account with no usable password (a code-only panel,
        // or none set) and a real one all pay for one hash check: validateCredentials
        // would return false for a null password without hashing anything.
        if (! $user instanceof Authenticatable || ! $accepts || blank($user->getAuthPassword())) {
            $this->spendUnknownEmailCheck();
            $this->failAuthentication($user);
        }

        if (! $provider->validateCredentials($user, $this->only('password'))) {
            $this->failAuthentication($user);
        }

        // The failure is deliberately indistinguishable from a wrong password,
        // so the form never discloses that the address belongs to a real but
        // disabled account.
        if (! $this->isEnabled($user)) {
            $this->failAuthentication($user);
        }

        RateLimiter::clear($this->throttleKey());
        RateLimiter::clear($this->captchaKey());
        $this->releaseAddressSlots();

        return $user;
    }

    /**
     * Refuse the attempt when this `email|ip` or the address has used up its
     * failures. The attempt has already been counted, so `> limit` is the same as
     * "the limit was reached before it".
     *
     * @throws ValidationException
     */
    private function ensureIsNotRateLimited(): void
    {
        if (RateLimiter::attempts($this->throttleKey()) <= 5 && RateLimiter::attempts($this->ipThrottleKey()) <= 20) {
            return;
        }

        event(new Lockout($this));

        $this->throwThrottled(max(
            RateLimiter::availableIn($this->throttleKey()),
            RateLimiter::availableIn($this->ipThrottleKey()),
        ));
    }

    /** @throws ValidationException */
    private function throwThrottled(int $seconds): never
    {
        throw ValidationException::withMessages([
            'email' => __('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    /**
     * The CAPTCHA counters outlive the one-minute lockout: three guesses a
     * minute never lock anyone out, yet each is a failure the CAPTCHA remembers.
     * The address counter is not cleared by a success, or one account of the
     * attacker's own would reset a spray across other people's emails.
     */
    private function countAttempt(): void
    {
        RateLimiter::increment($this->throttleKey());
        RateLimiter::increment($this->ipThrottleKey());
        RateLimiter::increment($this->captchaKey(), $this->captchaDecay());
        RateLimiter::increment($this->captchaIpKey(), $this->captchaDecay());
    }

    /** An attempt that was not a failed sign-in (a success, or a refused CAPTCHA) leaves the address counters as they were. */
    private function releaseAddressSlots(): void
    {
        CaptchaGate::release($this->ipThrottleKey(), 60);
        CaptchaGate::release($this->captchaIpKey(), $this->captchaDecay());
    }

    private function releaseAttempt(): void
    {
        CaptchaGate::release($this->throttleKey(), 60);
        CaptchaGate::release($this->captchaKey(), $this->captchaDecay());
        $this->releaseAddressSlots();
    }

    private function captchaKey(): string
    {
        return 'captcha|'.$this->throttleKey();
    }

    private function captchaIpKey(): string
    {
        return 'captcha-'.$this->ipThrottleKey();
    }

    private function captchaDecay(): int
    {
        return (int) config('captcha.window_minutes') * 60;
    }

    /**
     * Asked once this `email|ip` key, or the address, has failed enough times
     * (the current attempt is already counted, hence `>`), and before the
     * credentials are looked at, so an unknown address and a real one answer
     * alike. A refused answer is not a failed sign-in: it gives its slot back and
     * so never adds to the lock. The verifier is asked again for every attempt,
     * because a provider accepts each answer only once.
     */
    private function ensureCaptchaPassed(): void
    {
        if (! $this->captchaRequired(afterThisAttempt: false)) {
            return;
        }

        $gate = app(CaptchaGate::class);
        $blocked = $gate->blockedFor($this->ip());

        if ($blocked !== null) {
            $this->releaseAttempt();
            $this->throwThrottled($blocked);
        }

        $verdict = $gate->verify(
            $this->captchaPopulation(),
            $this->string('captcha_key')->value() ?: null,
            $this->string('captcha_token')->value() ?: null,
            $this->ip(),
        );

        if ($verdict !== CaptchaVerdict::Passed) {
            $this->releaseAttempt();
            $this->refuseCaptcha($verdict);
        }
    }

    /**
     * @param  bool  $afterThisAttempt  Whether the next attempt, rather than this one, is being asked about.
     */
    private function captchaRequired(bool $afterThisAttempt): bool
    {
        if (! CaptchaSettings::enabledFor($this->captchaPopulation())) {
            return false;
        }

        $offset = $afterThisAttempt ? 0 : 1;

        return RateLimiter::attempts($this->captchaKey()) - $offset >= (int) config('captcha.after_failures')
            || RateLimiter::attempts($this->captchaIpKey()) - $offset >= (int) config('captcha.ip_after_failures');
    }

    /**
     * An unknown email pays for one hash check, so it answers no faster than a
     * wrong password and the timing does not reveal which addresses have accounts.
     * The dummy hash is cached across workers, keyed by the hasher config so a
     * cost change makes a new one.
     */
    private function spendUnknownEmailCheck(): void
    {
        $dummy = Cache::rememberForever(
            'auth.dummy-password-hash.'.hash('xxh3', json_encode(config('hashing'), JSON_THROW_ON_ERROR)),
            fn (): string => Hash::make(Str::random(40)),
        );

        Hash::check($this->string('password')->value(), $dummy);
    }

    /**
     * Reject the attempt, and dispatch `Failed` so it reaches the audit trail.
     *
     * @throws ValidationException
     */
    private function failAuthentication(?Authenticatable $user): never
    {
        event(new Failed($this->guardName(), $user, [
            'email' => $this->string('email')->value(),
        ]));

        if ($this->captchaRequired(afterThisAttempt: true)) {
            $this->failWithCaptchaRequired();
        }

        throw ValidationException::withMessages([
            'email' => __('auth.failed'),
        ]);
    }
}
