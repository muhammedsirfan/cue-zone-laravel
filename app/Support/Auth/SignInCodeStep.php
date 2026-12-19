<?php

declare(strict_types=1);

namespace App\Support\Auth;

use App\Enums\FoundationApiError;
use App\Enums\OtpChannelEnum;
use App\Enums\OtpPurposeEnum;
use App\Models\User;
use App\Support\Api\ApiException;
use App\Support\Otp\OtpService;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Auth;

/**
 * The emailed-code step after a password, for a panel whose users must pass both.
 *
 * Nobody is signed in while it is outstanding: the password step only records
 * who passed it, and {@see self::complete()} signs them in once the code
 * verifies. The code has a purpose of its own, so the code-only sign-in form
 * cannot use up its guesses or its send caps.
 */
final readonly class SignInCodeStep
{
    public const string PENDING_KEY = 'sign_in_code.pending';

    /** Set for the user id that passed the code in this session. */
    public const string VERIFIED_KEY = 'sign_in_code.verified_for';

    /** Why the first code could not go out, for the code page to show once. */
    public const string SEND_ERROR_KEY = 'sign_in_code.send_error';

    private const int PENDING_MINUTES = 15;

    public function __construct(private OtpService $otp) {}

    public function begin(User $user, bool $remember, Session $session): void
    {
        $session->put(self::PENDING_KEY, [
            'id' => $user->getAuthIdentifier(),
            'panel' => $user->panel()?->value,
            'remember' => $remember,
            'expires_at' => now()->addMinutes(self::PENDING_MINUTES)->getTimestamp(),
        ]);
        $session->forget([self::SEND_ERROR_KEY, self::VERIFIED_KEY]);

        $error = $this->send($user);

        // A code sent moments ago is still valid, so a cooldown is not worth showing.
        if ($error instanceof ApiException && $error->errorCode() !== FoundationApiError::OtpResendTooSoon) {
            $session->put(self::SEND_ERROR_KEY, $error->getMessage());
        }
    }

    /**
     * The account that passed the password in this session, or null when there
     * is none, it has expired, or the account changed since (disabled, or moved
     * to a panel with another sign-in method).
     */
    public function pendingUser(Session $session): ?User
    {
        $pending = $session->get(self::PENDING_KEY);
        $user = is_array($pending) && ($pending['expires_at'] ?? 0) > now()->getTimestamp()
            ? User::query()->find($pending['id'] ?? null)
            : null;

        if ($user?->isAccountActive() === true
            && $user->loginMethod()->needsCodeAfterPassword()
            && $user->panel()?->value === $pending['panel']) {
            return $user;
        }

        $session->forget([self::PENDING_KEY, self::SEND_ERROR_KEY]);

        return null;
    }

    /** Signs the user in, with a remember cookie only if they asked for one at the password step. */
    public function complete(User $user, Session $session): void
    {
        $remember = (bool) ($session->get(self::PENDING_KEY)['remember'] ?? false);

        $session->forget([self::PENDING_KEY, self::SEND_ERROR_KEY]);
        Auth::login($user, $remember);
        $session->regenerate();
        $this->markPassed($user, $session);
    }

    /** Records that this session's user passed the code, for later requests in it. */
    public function markPassed(User $user, Session $session): void
    {
        $session->put(self::VERIFIED_KEY, $user->getAuthIdentifier());
    }

    public function hasPassed(User $user, Session $session): bool
    {
        return $session->get(self::VERIFIED_KEY) === $user->getAuthIdentifier();
    }

    /** The reason no code went out, or null when one did. */
    public function send(User $user): ?ApiException
    {
        try {
            $this->otp->send(OtpPurposeEnum::SignInStep, OtpChannelEnum::Email, $user->email);
        } catch (ApiException $exception) {
            return $exception;
        }

        return null;
    }
}
