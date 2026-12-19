<?php

declare(strict_types=1);

namespace App\Support;

use App\Contracts\CaptchaVerifier;
use App\Contracts\ResolvesCustomerSmsNumbers;
use App\Contracts\SmsTransport;
use App\Support\Captcha\FakeCaptcha;
use App\Support\Captcha\TurnstileCaptcha;
use App\Support\Sms\FakeSmsTransport;
use App\Support\Sms\LogSmsTransport;
use App\Support\Sms\NoCustomerSmsNumbers;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Contracts\Foundation\Application;
use RuntimeException;
use Throwable;

/**
 * Settings production must never run with: debug on, a missing or published
 * app key, a mailer or SMS transport that writes messages to a log or drops them, an insecure
 * session cookie behind https, and a proxy list that trusts every caller.
 *
 * Enforced while serving web requests and when a long-running worker starts.
 * A deploy runs `key:generate`, `config:cache`, `package:discover`, `migrate`
 * and `down` before the environment is final, and refusing to boot them would
 * leave nothing to fix the config with. `privacy:check` reports overlapping
 * problems from the console.
 */
final class ProductionConfigCheck
{
    /** Keys committed to this repository: anyone holding it can forge signed URLs and decrypt cookies. */
    public const array PUBLISHED_APP_KEYS = [
        'base64:NClFlYGCLQeVcXUzprmu4wfWvfvT/lE9os2OluDruNI=',
        'base64:tfvKaL+L7pN3eSqV7gXKrhddBkMwZ4Sef4OM8TWtEik=',
    ];

    /** Cloudflare's dummy Turnstile site keys (`1x00000000000000000000AA`) and secrets (`1x0000000000000000000000000000000AA`). */
    private const string CLOUDFLARE_TEST_KEY = '/^[123]x0{20,}[A-Z]{2}$/';

    /** Any other environment name, `prod` and `Production` included, is checked. */
    private const array DEVELOPMENT_ENVIRONMENTS = ['local', 'testing', 'development', 'dev'];

    /** Staging may boot with a log mailer, but `privacy:check` still audits it. */
    private const array UNCHECKED_ENVIRONMENTS = [...self::DEVELOPMENT_ENVIRONMENTS, 'staging'];

    /** Commands that stay up and serve work: a refusal at start is the only time anyone sees it. */
    private const array WORKER_COMMANDS = [
        'queue:work', 'queue:listen', 'schedule:run', 'schedule:work', 'reverb:start',
        'horizon', 'horizon:supervisor', 'horizon:work',
        'octane:start', 'octane:frankenphp', 'octane:roadrunner', 'octane:swoole',
    ];

    /** @return list<string> */
    public static function problems(): array
    {
        $problems = [];

        if (config('app.debug') === true) {
            $problems[] = 'APP_DEBUG must be false: error pages disclose environment variables and query bindings.';
        }

        $key = mb_trim((string) config('app.key'));

        if ($key === '' || self::isPublishedKey($key)) {
            $problems[] = 'APP_KEY must be set to a key of your own: run `php artisan key:generate`. An empty or published key lets anyone forge signed URLs and decrypt cookies.';
        }

        if (self::publishedPreviousKeyInUse()) {
            $problems[] = 'APP_PREVIOUS_KEYS must not list a published key: the framework still decrypts cookies and payloads with it, so anyone holding this repository can forge them.';
        }

        $visited = [];
        array_push($problems, ...self::mailerProblems((string) config('mail.default'), $visited));

        if (str_starts_with(mb_strtolower((string) config('app.url')), 'https://') && ! filter_var(config('session.secure'), FILTER_VALIDATE_BOOL)) {
            $problems[] = 'SESSION_SECURE_COOKIE must be true while APP_URL is https: the session cookie would also be sent over plain HTTP.';
        }

        foreach ((array) config('proxies.trusted') as $entry) {
            if (self::trustsEveryAddress((string) $entry)) {
                $problems[] = 'TRUSTED_PROXIES must list the proxy addresses, not every address (`*`, `**`, `0.0.0.0/0`, `::/0`): the caller could pick its own IP through X-Forwarded-For and dodge every per-IP throttle.';

                break;
            }
        }

        if (config('sanctum.expiration') !== null && (int) config('security.tokens.idle_days') > 0) {
            $problems[] = 'SANCTUM_TOKEN_EXPIRATION must be empty while TOKEN_IDLE_DAYS is above 0: Sanctum would end every token that many minutes after creation, signing out customers who use the app daily.';
        }

        if ((int) config('security.tokens.idle_days') === 0 && config('security.tokens.max_days') === null && config('sanctum.expiration') === null) {
            $problems[] = 'TOKEN_IDLE_DAYS, TOKEN_MAX_DAYS and SANCTUM_TOKEN_EXPIRATION are all off: customer API tokens would never expire. Set TOKEN_IDLE_DAYS or TOKEN_MAX_DAYS.';
        }

        array_push($problems, ...self::smsProblems());
        array_push($problems, ...self::captchaProblems());

        if (in_array(config('cache.default'), ['array', 'null'], true)) {
            $problems[] = 'CACHE_STORE must not be `array` or `null`: they forget every lock and counter between requests, so the one-time code send locks and the rate limiters would not hold. Use redis or database; `file` is not shared between hosts.';
        }

        if (filled(config('security.otp.fixed_code'))) {
            $problems[] = 'OTP_FIXED_CODE must be empty: every SMS code to a listed test number would be that one value, so anyone who knows it signs in as that number.';
        }

        return $problems;
    }

    public static function assertSafe(): void
    {
        $problems = self::problems();

        if ($problems !== []) {
            // The reason goes to the log; the error page must not render a debug trace.
            config(['app.debug' => false]);

            throw new RuntimeException("Refusing to start with an unsafe production configuration:\n- ".implode("\n- ", $problems));
        }
    }

    public static function isDevelopmentEnvironment(): bool
    {
        return app()->environment(self::DEVELOPMENT_ENVIRONMENTS);
    }

    public static function enforce(Application $app): void
    {
        if ($app->environment(self::UNCHECKED_ENVIRONMENTS)) {
            return;
        }

        if (! $app->runningInConsole()) {
            self::assertSafe();

            return;
        }

        $app['events']->listen(CommandStarting::class, function (CommandStarting $event): void {
            if (in_array($event->command, self::WORKER_COMMANDS, true)) {
                self::assertSafe();
            }
        });
    }

    public static function isPublishedKey(mixed $key): bool
    {
        return in_array(mb_trim((string) $key), self::PUBLISHED_APP_KEYS, true);
    }

    public static function publishedPreviousKeyInUse(): bool
    {
        return array_any((array) config('app.previous_keys'), self::isPublishedKey(...));
    }

    /**
     * A failover mailer falls through to `log` when the transports before it
     * fail, so one failed send would write the whole message to the log; a
     * roundrobin mailer sends through every mailer it lists.
     *
     * @param  array<string, true>  $visited
     * @return list<string>
     */
    public static function mailerProblems(string $name, array &$visited): array
    {
        if (isset($visited[$name])) {
            return [];
        }

        $visited[$name] = true;
        $mailer = config("mail.mailers.{$name}");

        if (! is_array($mailer)) {
            return ["MAIL_MAILER: mailer `{$name}` is not defined in config/mail.php, so the transport behind it cannot be checked."];
        }

        $transport = $mailer['transport'] ?? null;

        if (in_array($transport, ['log', 'array'], true)) {
            return ["MAIL_MAILER: mailer `{$name}` uses the `{$transport}` transport: every email would be written to a log or dropped."];
        }

        $problems = [];

        if (in_array($transport, ['failover', 'roundrobin'], true)) {
            foreach ((array) ($mailer['mailers'] ?? []) as $inner) {
                array_push($problems, ...self::mailerProblems((string) $inner, $visited));
            }
        }

        return $problems;
    }

    /**
     * Judged by the class the container resolves, not the driver name, so a
     * project that rebinds the contract or names its own driver `log` is
     * still judged on what actually sends.
     *
     * @return list<string>
     */
    private static function smsProblems(): array
    {
        try {
            $transport = app(SmsTransport::class);
        } catch (Throwable $e) {
            return ['SMS_DRIVER: the SMS transport cannot be resolved ('.$e->getMessage().'), so no text message would be sent.'];
        } finally {
            // Boot order: a binding a later provider makes must replace the instance resolved here.
            app()->forgetInstance(SmsTransport::class);
        }

        if ($transport instanceof LogSmsTransport || $transport instanceof FakeSmsTransport) {
            return ['SMS_DRIVER: `'.config('sms.driver').'` resolves to '.$transport::class.', which writes messages to a log or drops them. Register a real driver in config/project/integrations.php and select it, or select `none` if the project sends no SMS.'];
        }

        return self::smsCapProblems();
    }

    /**
     * A project that gives customers phone numbers can text them all: with no
     * daily cap, one bad campaign has no ceiling on what it sends.
     *
     * @return list<string>
     */
    private static function smsCapProblems(): array
    {
        try {
            $numbers = app(ResolvesCustomerSmsNumbers::class);
        } catch (Throwable) {
            return [];
        } finally {
            app()->forgetInstance(ResolvesCustomerSmsNumbers::class);
        }

        if ($numbers instanceof NoCustomerSmsNumbers || (int) config('sms.campaign_daily_cap') > 0) {
            return [];
        }

        return ['SMS_CAMPAIGN_DAILY_CAP must be above 0 while customers have phone numbers: with no cap a single campaign has no ceiling on the texts it sends.'];
    }

    /**
     * Judged by the resolved class like the SMS transport. The Turnstile keys are
     * checked only while a sign-in or a code request asks for a CAPTCHA: without them every answer
     * would be refused and nobody past the threshold could sign in or get a code.
     *
     * @return list<string>
     */
    private static function captchaProblems(): array
    {
        try {
            $verifier = app(CaptchaVerifier::class);
        } catch (Throwable $e) {
            return ['CAPTCHA_DRIVER: the CAPTCHA verifier cannot be resolved ('.$e->getMessage().'), so no sign-in could pass one.'];
        } finally {
            app()->forgetInstance(CaptchaVerifier::class);
        }

        if ($verifier instanceof FakeCaptcha) {
            return ['CAPTCHA_DRIVER: `'.config('captcha.driver').'` resolves to '.$verifier::class.', which accepts a known answer. Select `turnstile`, register a real driver in config/project/integrations.php, or select `none` if the project uses no CAPTCHA.'];
        }

        $asked = config('captcha.staff') || config('captcha.customer') || config('captcha.otp');

        if (! $verifier instanceof TurnstileCaptcha || ! $asked) {
            return [];
        }

        $problems = [];

        if (blank(config('captcha.site_key')) || blank(config('captcha.secret'))) {
            $problems[] = 'CAPTCHA_SITE_KEY and CAPTCHA_SECRET must be set while the `turnstile` CAPTCHA driver is active: without them every answer is refused.';
        }

        foreach (['site_key' => 'CAPTCHA_SITE_KEY', 'secret' => 'CAPTCHA_SECRET'] as $key => $env) {
            if (preg_match(self::CLOUDFLARE_TEST_KEY, (string) config("captcha.{$key}")) === 1) {
                $problems[] = "{$env} is one of Cloudflare's published test keys: it passes or refuses every answer. Use the keys of your own Turnstile widget.";
            }
        }

        if ((array) config('captcha.hostnames') === []) {
            $problems[] = 'CAPTCHA_HOSTNAMES must list the hostnames of this app while the `turnstile` CAPTCHA driver is active: a token solved on another site that uses the same widget would otherwise be accepted.';
        }

        return $problems;
    }

    private static function trustsEveryAddress(string $entry): bool
    {
        $entry = mb_strtolower(mb_trim($entry));

        return in_array($entry, ['*', '**'], true) || preg_match('#/0+$#', $entry) === 1;
    }
}
