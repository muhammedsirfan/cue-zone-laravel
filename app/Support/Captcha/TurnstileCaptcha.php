<?php

declare(strict_types=1);

namespace App\Support\Captcha;

use App\Contracts\CaptchaVerifier;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Cloudflare Turnstile siteverify. A timeout, a connection error, a non-2xx
 * answer or anything but `success: true` is never `Passed`. A success is not
 * cached: Cloudflare accepts each token once, so a replay comes back as a
 * `timeout-or-duplicate` error.
 */
final class TurnstileCaptcha implements CaptchaVerifier
{
    public const string VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    /** Turnstile tokens are at most 2048 characters; anything longer is refused unsent. */
    private const int MAX_TOKEN_LENGTH = 2048;

    public function challenge(): ?CaptchaChallenge
    {
        return null;
    }

    public function verify(?string $key, ?string $answer, ?string $ip, ?string $action = null): CaptchaVerdict
    {
        $token = mb_trim((string) $answer);
        $secret = config('captcha.secret');

        if ($token === '') {
            return CaptchaVerdict::Missing;
        }

        if (! is_string($secret) || $secret === '' || mb_strlen($token) > self::MAX_TOKEN_LENGTH) {
            return CaptchaVerdict::Wrong;
        }

        $payload = ['secret' => $secret, 'response' => $token];

        if ($ip !== null && $ip !== '') {
            $payload['remoteip'] = $ip;
        }

        try {
            $response = Http::asForm()->timeout(5)->post(self::VERIFY_URL, $payload);
        } catch (Throwable $exception) {
            report($exception);

            return CaptchaVerdict::Wrong;
        }

        if (! $response->successful() || $response->json('success') !== true) {
            return $response->successful() && in_array('timeout-or-duplicate', (array) $response->json('error-codes'), true)
                ? CaptchaVerdict::Expired
                : CaptchaVerdict::Wrong;
        }

        return $this->answersThisSite($response, $action) ? CaptchaVerdict::Passed : CaptchaVerdict::Wrong;
    }

    /**
     * A token solved on another site, or for another action, must not open this
     * one. Cloudflare's test keys answer without `action` or a real hostname;
     * staging uses them, production never may.
     */
    private function answersThisSite(Response $response, ?string $action): bool
    {
        if ($response->json('metadata.result_with_testing_key') === true) {
            return ! app()->isProduction();
        }

        $hostnames = (array) config('captcha.hostnames');

        if ($hostnames !== [] && ! in_array($response->json('hostname'), $hostnames, true)) {
            return false;
        }

        return $action === null || $response->json('action') === $action;
    }
}
