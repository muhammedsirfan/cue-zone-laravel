<?php

declare(strict_types=1);

use App\Contracts\CaptchaVerifier;
use App\Contracts\SmsTransport;
use App\Support\Captcha\FakeCaptcha;
use App\Support\ProductionConfigCheck;
use App\Support\Sms\FakeSmsTransport;
use App\Support\Sms\LogSmsTransport;
use App\Support\Sms\NullSmsTransport;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Foundation\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\Process\Process;
use Tests\Fixtures\GatewayCaptchaVerifier;
use Tests\Fixtures\GatewaySmsTransport;

/**
 * A production-safe baseline: every check passes until a test breaks one setting.
 */
beforeEach(function (): void {
    config([
        'app.debug' => false,
        'app.key' => 'base64:'.base64_encode(str_repeat('k', 32)),
        'app.url' => 'https://example.com',
        'mail.default' => 'smtp',
        'session.secure' => true,
        'proxies.trusted' => [],
        'app.previous_keys' => [],
        'cache.default' => 'redis',
        'sms.driver' => 'gateway',
        'sms.drivers' => [...config('sms.drivers'), 'gateway' => GatewaySmsTransport::class],
    ]);
    app()->forgetInstance(SmsTransport::class);
    config([
        'captcha.driver' => 'turnstile',
        'captcha.site_key' => 'site-key',
        'captcha.secret' => 'secret',
        'captcha.hostnames' => ['app.example.com'],
        'captcha.staff' => true,
        'captcha.customer' => true,
    ]);
    app()->forgetInstance(CaptchaVerifier::class);
});

afterEach(function (): void {
    runningInConsole(true);
});

function runningInConsole(bool $value): void
{
    $property = new ReflectionProperty(Application::class, 'isRunningInConsole');
    $property->setValue(app(), $value);
}

function problemText(): string
{
    return implode("\n", ProductionConfigCheck::problems());
}

it('finds nothing wrong with a safe production config', function (): void {
    expect(ProductionConfigCheck::problems())->toBe([]);
});

it('refuses APP_DEBUG on', function (): void {
    config(['app.debug' => true]);

    expect(problemText())->toContain('APP_DEBUG');
});

it('refuses an empty APP_KEY', function (string $key): void {
    config(['app.key' => $key]);

    expect(problemText())->toContain('APP_KEY');
})->with(['empty' => [''], 'whitespace' => ['  ']]);

it('refuses an unset APP_KEY', function (): void {
    config(['app.key' => null]);

    expect(problemText())->toContain('APP_KEY');
});

it('refuses a key published in this repository', function (): void {
    config(['app.key' => ProductionConfigCheck::PUBLISHED_APP_KEYS[0]]);

    expect(problemText())->toContain('APP_KEY');
});

it('refuses a published key kept in APP_PREVIOUS_KEYS', function (): void {
    config(['app.previous_keys' => [
        'base64:'.base64_encode(str_repeat('o', 32)),
        ' '.ProductionConfigCheck::PUBLISHED_APP_KEYS[1].' ',
    ]]);

    expect(problemText())->toContain('APP_PREVIOUS_KEYS');
});

it('accepts previous keys of your own', function (): void {
    config(['app.previous_keys' => ['base64:'.base64_encode(str_repeat('o', 32))]]);

    expect(ProductionConfigCheck::problems())->toBe([]);
});

it('refuses the log and array mailers', function (string $mailer): void {
    config(['mail.default' => $mailer]);

    expect(problemText())->toContain("MAIL_MAILER: mailer `{$mailer}` uses the `{$mailer}` transport");
})->with(['log', 'array']);

it('refuses a failover or roundrobin mailer that lists log or array', function (string $transport): void {
    config([
        'mail.mailers.chain' => ['transport' => $transport, 'mailers' => ['smtp', 'array']],
        'mail.default' => 'chain',
    ]);

    expect(problemText())->toContain('mailer `array` uses the `array` transport');
})->with(['failover', 'roundrobin']);

it('refuses the shipped failover mailer, which falls back to log', function (): void {
    config(['mail.default' => 'failover']);

    expect(problemText())->toContain('mailer `log` uses the `log` transport');
});

it('refuses a custom mailer name on the log transport', function (): void {
    config(['mail.mailers.codes' => ['transport' => 'log'], 'mail.default' => 'codes']);

    expect(problemText())->toContain('mailer `codes` uses the `log` transport');
});

it('refuses a default mailer that is not defined', function (): void {
    config(['mail.default' => 'nowhere']);

    expect(problemText())->toContain('mailer `nowhere` is not defined');
});

it('passes a failover of real transports and survives a cycle', function (): void {
    config([
        'mail.mailers.primary' => ['transport' => 'smtp'],
        'mail.mailers.backup' => ['transport' => 'failover', 'mailers' => ['primary', 'cyclic']],
        'mail.mailers.cyclic' => ['transport' => 'roundrobin', 'mailers' => ['backup', 'primary']],
        'mail.default' => 'backup',
    ]);

    expect(ProductionConfigCheck::problems())->toBe([]);
});

it('refuses an insecure session cookie when APP_URL is https', function (mixed $secure): void {
    config(['session.secure' => $secure, 'app.url' => 'https://example.com']);

    expect(problemText())->toContain('SESSION_SECURE_COOKIE');
})->with([false, null]);

it('accepts the string form of a secure session cookie', function (): void {
    config(['session.secure' => 'true']);

    expect(ProductionConfigCheck::problems())->toBe([]);
});

it('lets an http APP_URL keep an insecure session cookie', function (): void {
    config(['session.secure' => false, 'app.url' => 'http://example.test']);

    expect(ProductionConfigCheck::problems())->toBe([]);
});

it('refuses TRUSTED_PROXIES=*', function (): void {
    config(['proxies.trusted' => ['*']]);

    expect(problemText())->toContain('TRUSTED_PROXIES');
});

it('refuses a wildcard hidden in a longer proxy list', function (): void {
    config(['proxies.trusted' => ['10.0.0.0/8', '*']]);

    expect(problemText())->toContain('TRUSTED_PROXIES');
});

it('refuses every proxy entry that trusts all addresses', function (string $entry): void {
    config(['proxies.trusted' => ['10.0.0.0/8', $entry]]);

    expect(problemText())->toContain('TRUSTED_PROXIES');
})->with(['*', '**', '0.0.0.0/0', '::/0', ' * ', '0:0:0:0:0:0:0:0/0', '0.0.0.0/00']);

it('accepts a listed proxy address', function (): void {
    config(['proxies.trusted' => ['10.0.0.0/8']]);

    expect(ProductionConfigCheck::problems())->toBe([]);
});

it('refuses the log and fake SMS drivers', function (string $driver): void {
    config(['sms.driver' => $driver]);
    app()->forgetInstance(SmsTransport::class);

    expect(problemText())->toContain('SMS_DRIVER');
})->with(['log', 'fake']);

it('allows the none SMS driver', function (): void {
    config(['sms.driver' => 'none']);
    app()->forgetInstance(SmsTransport::class);

    expect(app(SmsTransport::class))->toBeInstanceOf(NullSmsTransport::class)
        ->and(ProductionConfigCheck::problems())->toBe([]);
});

it('judges the SMS transport by its resolved class, not the driver name', function (): void {
    config(['sms.driver' => 'log', 'sms.drivers.log' => GatewaySmsTransport::class]);
    app()->forgetInstance(SmsTransport::class);

    expect(ProductionConfigCheck::problems())->toBe([]);

    config(['sms.driver' => 'gateway', 'sms.drivers.gateway' => FakeSmsTransport::class]);
    app()->forgetInstance(SmsTransport::class);

    expect(problemText())->toContain('SMS_DRIVER');
});

it('judges a transport the project rebinds in the container', function (): void {
    app()->instance(SmsTransport::class, new LogSmsTransport);

    expect(problemText())->toContain('SMS_DRIVER');
});

it('does not keep the transport it resolved for the check', function (): void {
    $before = app(SmsTransport::class);

    ProductionConfigCheck::problems();

    expect(app(SmsTransport::class))->not->toBe($before);
});

it('refuses an SMS driver that cannot be resolved', function (): void {
    config(['sms.driver' => 'missing']);
    app()->forgetInstance(SmsTransport::class);

    expect(problemText())->toContain('SMS_DRIVER')->toContain('missing');
});

it('refuses the fake CAPTCHA driver', function (): void {
    config(['captcha.driver' => 'fake']);
    app()->forgetInstance(CaptchaVerifier::class);

    expect(problemText())->toContain('CAPTCHA_DRIVER')->toContain('fake');
});

it('judges the CAPTCHA verifier by its resolved class, not the driver name', function (): void {
    config(['captcha.driver' => 'fake', 'captcha.drivers.fake' => GatewayCaptchaVerifier::class]);
    app()->forgetInstance(CaptchaVerifier::class);

    expect(ProductionConfigCheck::problems())->toBe([]);

    config(['captcha.driver' => 'gateway', 'captcha.drivers.gateway' => FakeCaptcha::class]);
    app()->forgetInstance(CaptchaVerifier::class);

    expect(problemText())->toContain('CAPTCHA_DRIVER');
});

it('judges a CAPTCHA verifier the project rebinds in the container', function (): void {
    app()->instance(CaptchaVerifier::class, new FakeCaptcha);

    expect(problemText())->toContain('CAPTCHA_DRIVER');
});

it('does not keep the CAPTCHA verifier it resolved for the check', function (): void {
    $before = app(CaptchaVerifier::class);

    ProductionConfigCheck::problems();

    expect(app(CaptchaVerifier::class))->not->toBe($before);
});

it('refuses a CAPTCHA driver that cannot be resolved', function (): void {
    config(['captcha.driver' => 'missing']);
    app()->forgetInstance(CaptchaVerifier::class);

    expect(problemText())->toContain('CAPTCHA_DRIVER')->toContain('missing');
});

it('allows the none CAPTCHA driver', function (): void {
    config(['captcha.driver' => 'none', 'captcha.site_key' => null, 'captcha.secret' => null]);
    app()->forgetInstance(CaptchaVerifier::class);

    expect(ProductionConfigCheck::problems())->toBe([]);
});

it('refuses Turnstile without its keys while a sign-in asks for a CAPTCHA', function (string $key): void {
    config(["captcha.{$key}" => null]);

    expect(problemText())->toContain('CAPTCHA_SITE_KEY');
})->with(['site_key', 'secret']);

it('allows Turnstile without keys once no sign-in or code request asks', function (): void {
    config(['captcha.site_key' => null, 'captcha.secret' => null, 'captcha.staff' => false, 'captcha.customer' => false, 'captcha.otp' => false]);

    expect(ProductionConfigCheck::problems())->toBe([]);
});

it('refuses a misconfigured Turnstile while only code requests ask for a CAPTCHA', function (): void {
    config(['captcha.site_key' => null, 'captcha.hostnames' => [], 'captcha.staff' => false, 'captcha.customer' => false, 'captcha.otp' => true]);

    expect(problemText())->toContain('CAPTCHA_SITE_KEY')->toContain('CAPTCHA_HOSTNAMES');
});

it('refuses Cloudflare\'s published test keys', function (string $key, string $value): void {
    config(["captcha.{$key}" => $value]);

    expect(problemText())->toContain('test key');
})->with([
    ['site_key', '1x00000000000000000000AA'],
    ['site_key', '2x00000000000000000000AB'],
    ['site_key', '3x00000000000000000000FF'],
    ['site_key', '1x00000000000000000000BB'],
    ['secret', '1x0000000000000000000000000000000AA'],
    ['secret', '2x0000000000000000000000000000000AA'],
    ['secret', '3x0000000000000000000000000000000AA'],
]);

it('requires CAPTCHA_HOSTNAMES while Turnstile is asked for', function (): void {
    config(['captcha.hostnames' => []]);

    expect(problemText())->toContain('CAPTCHA_HOSTNAMES');

    config(['captcha.staff' => false, 'captcha.customer' => false, 'captcha.otp' => false]);

    expect(ProductionConfigCheck::problems())->toBe([]);
});

it('lists every problem at once in the exception message', function (): void {
    config([
        'app.debug' => true,
        'app.key' => '',
        'mail.default' => 'log',
        'session.secure' => false,
        'proxies.trusted' => ['*'],
    ]);

    expect(ProductionConfigCheck::problems())->toHaveCount(5);

    try {
        ProductionConfigCheck::assertSafe();
        $this->fail('assertSafe did not throw');
    } catch (RuntimeException $e) {
        expect($e->getMessage())
            ->toContain('Refusing to start')
            ->toContain('APP_DEBUG')
            ->toContain('APP_KEY')
            ->toContain('MAIL_MAILER')
            ->toContain('SESSION_SECURE_COOKIE')
            ->toContain('TRUSTED_PROXIES');
    }
});

it('switches debug off before refusing so the error page stays plain', function (): void {
    config(['app.debug' => true]);

    expect(fn () => ProductionConfigCheck::assertSafe())->toThrow(RuntimeException::class, 'APP_DEBUG')
        ->and(config('app.debug'))->toBeFalse();
});

it('does not throw when the config is safe', function (): void {
    expect(fn () => ProductionConfigCheck::assertSafe())->not->toThrow(RuntimeException::class);
});

describe('enforce at boot', function (): void {
    beforeEach(function (): void {
        config(['app.debug' => true, 'mail.default' => 'log']);
    });

    it('throws in production when serving a web request', function (): void {
        app()->detectEnvironment(fn (): string => 'production');
        runningInConsole(false);

        expect(fn () => ProductionConfigCheck::enforce(app()))->toThrow(RuntimeException::class, 'APP_DEBUG');
    });

    it('throws in any environment that is not a known non-production one', function (string $environment): void {
        app()->detectEnvironment(fn (): string => $environment);
        runningInConsole(false);

        expect(fn () => ProductionConfigCheck::enforce(app()))->toThrow(RuntimeException::class, 'APP_DEBUG');
    })->with(['production', 'prod', 'Production', 'live', 'PRODUCTION']);

    it('never throws in local, testing, staging or development', function (string $environment): void {
        app()->detectEnvironment(fn (): string => $environment);
        runningInConsole(false);

        expect(fn () => ProductionConfigCheck::enforce(app()))->not->toThrow(RuntimeException::class);
    })->with(['local', 'testing', 'staging', 'development', 'dev']);

    it('does not block a console command in production', function (): void {
        app()->detectEnvironment(fn (): string => 'production');
        runningInConsole(true);

        expect(fn () => ProductionConfigCheck::enforce(app()))->not->toThrow(RuntimeException::class);
    });

    it('refuses to start a long-running worker in production', function (string $command): void {
        app()->detectEnvironment(fn (): string => 'production');
        runningInConsole(true);
        ProductionConfigCheck::enforce(app());

        expect(fn () => event(new CommandStarting($command, new ArrayInput([]), new NullOutput)))
            ->toThrow(RuntimeException::class, 'APP_DEBUG');
    })->with([
        'queue:work', 'queue:listen', 'schedule:run', 'schedule:work', 'horizon', 'horizon:supervisor',
        'horizon:work', 'reverb:start', 'octane:start', 'octane:frankenphp', 'octane:roadrunner', 'octane:swoole',
    ]);

    it('lets one-shot commands start in production', function (?string $command): void {
        app()->detectEnvironment(fn (): string => 'production');
        runningInConsole(true);
        ProductionConfigCheck::enforce(app());

        expect(fn () => event(new CommandStarting($command, new ArrayInput([]), new NullOutput)))
            ->not->toThrow(RuntimeException::class);
    })->with([
        'key:generate', 'migrate', 'down', 'up', 'config:cache', 'about', 'queue:restart', 'schedule:list',
        'horizon:terminate', 'octane:reload', 'octane:stop', 'reverb:restart', 'queue:workers', null,
    ]);

    it('does not watch workers outside production', function (): void {
        app()->detectEnvironment(fn (): string => 'staging');
        runningInConsole(true);
        ProductionConfigCheck::enforce(app());

        expect(fn () => event(new CommandStarting('queue:work', new ArrayInput([]), new NullOutput)))
            ->not->toThrow(RuntimeException::class);
    });

    it('boots a production web request with a clean config', function (): void {
        config(['app.debug' => false, 'mail.default' => 'smtp']);
        app()->detectEnvironment(fn (): string => 'production');
        runningInConsole(false);

        expect(fn () => ProductionConfigCheck::enforce(app()))->not->toThrow(RuntimeException::class);
    });
});

it('runs when the foundation provider boots', function (): void {
    expect((string) file_get_contents(app_path('Providers/FoundationServiceProvider.php')))
        ->toContain('ProductionConfigCheck::enforce($this->app);');
});

/**
 * The check runs while providers boot and the test application is already
 * booted, so a real request needs a fresh application in a child process.
 * Everything that could reach a real service is pinned: the test database, the
 * array session and cache, and stderr for the log the operator would read.
 *
 * @param  array<string, string|false>  $env
 */
function productionProcess(array $command, array $env): Process
{
    $process = new Process([PHP_BINARY, ...$command], base_path(), [
        'APP_ENV' => 'production',
        'APP_RUNNING_IN_CONSOLE' => 'false',
        'APP_DEBUG' => 'false',
        'APP_KEY' => 'base64:'.base64_encode(str_repeat('z', 32)),
        'APP_URL' => 'https://example.com',
        'MAIL_MAILER' => 'smtp',
        'SESSION_SECURE_COOKIE' => 'true',
        'TRUSTED_PROXIES' => '',
        'SANCTUM_TOKEN_EXPIRATION' => '',
        'MAIL_PASSWORD' => 'mail-password-marker',
        'DB_CONNECTION' => 'mysql',
        'DB_HOST' => (string) config('database.connections.mysql.host'),
        'DB_PORT' => (string) config('database.connections.mysql.port'),
        'DB_DATABASE' => (string) config('database.connections.mysql.database'),
        'DB_USERNAME' => (string) config('database.connections.mysql.username'),
        'DB_PASSWORD' => (string) config('database.connections.mysql.password'),
        'SESSION_DRIVER' => 'array',
        'CACHE_STORE' => 'database',
        'QUEUE_CONNECTION' => 'sync',
        'BROADCAST_CONNECTION' => 'null',
        'LOG_CHANNEL' => 'stderr',
        'SMS_DRIVER' => 'none',
        // A developer's local .env (copied from .env.example) turns these on; the
        // child process would read them and refuse to boot for the wrong reason.
        'CAPTCHA_DRIVER' => 'none',
        'OTP_FIXED_CODE' => '',
        ...$env,
    ]);

    $process->setTimeout(60);
    $process->run();

    return $process;
}

/**
 * @param  array<string, string|false>  $env
 * @return array{status: int, body: string, log: string}
 */
function productionRequest(array $env = [], string $uri = '/login'): array
{
    $process = productionProcess([
        '-r',
        'require "vendor/autoload.php";'
        .'$app = require "bootstrap/app.php";'
        .'$response = $app->make(Illuminate\Contracts\Http\Kernel::class)->handle(Illuminate\Http\Request::create("https://example.com'.$uri.'", "GET"));'
        .'echo $response->getStatusCode(), "\n", $response->getContent();',
    ], $env);

    [$status, $body] = explode("\n", $process->getOutput(), 2) + [1 => ''];

    return ['status' => (int) $status, 'body' => $body, 'log' => $process->getErrorOutput()];
}

describe('production web request', function (): void {
    it('serves a page with a clean config', function (): void {
        $response = productionRequest();

        expect($response['status'])->toBe(200)
            ->and($response['log'])->not->toContain('Refusing to start');
    });

    it('answers 500 and leaks nothing for each unsafe setting', function (array $env, string $reason): void {
        $key = 'base64:'.base64_encode(str_repeat('s', 32));

        $response = productionRequest(['APP_KEY' => $key, ...$env]);

        expect($response['status'])->toBe(500)
            ->and($response['log'])->toContain('Refusing to start')->toContain($reason)
            ->and($response['body'])->not->toContain($key)->not->toContain(base64_encode(str_repeat('s', 32)))
            ->not->toContain('mail-password-marker')
            ->not->toContain('Refusing to start');
    })->with([
        'APP_DEBUG on' => [['APP_DEBUG' => 'true'], 'APP_DEBUG'],
        'MAIL_MAILER=log' => [['MAIL_MAILER' => 'log'], 'mailer `log` uses the `log` transport'],
        'MAIL_MAILER=array' => [['MAIL_MAILER' => 'array'], 'mailer `array` uses the `array` transport'],
        'failover that falls back to log' => [['MAIL_MAILER' => 'failover'], 'mailer `log` uses the `log` transport'],
        'insecure session cookie' => [['SESSION_SECURE_COOKIE' => 'false'], 'SESSION_SECURE_COOKIE'],
        'unset session cookie flag' => [['SESSION_SECURE_COOKIE' => 'null'], 'SESSION_SECURE_COOKIE'],
        'wildcard proxy' => [['TRUSTED_PROXIES' => '*'], 'TRUSTED_PROXIES'],
    ]);

    it('answers 500 for an empty or published APP_KEY without printing it', function (string $key): void {
        $response = productionRequest(['APP_KEY' => $key]);

        expect($response['status'])->toBe(500)
            ->and($response['log'])->toContain('APP_KEY must be set')
            ->and($response['body'])->not->toContain('mail-password-marker')->not->toContain('Refusing to start');

        if ($key !== '') {
            expect($response['body'])->not->toContain($key);
        }
    })->with([
        'empty' => [''],
        'published' => ProductionConfigCheck::PUBLISHED_APP_KEYS[0],
        'second published' => ProductionConfigCheck::PUBLISHED_APP_KEYS[1],
    ]);

    it('lists every problem at once', function (): void {
        $response = productionRequest([
            'APP_DEBUG' => 'true',
            'APP_KEY' => '',
            'MAIL_MAILER' => 'log',
            'SESSION_SECURE_COOKIE' => 'false',
            'TRUSTED_PROXIES' => '*',
        ]);

        expect($response['status'])->toBe(500)
            ->and($response['log'])
            ->toContain('APP_DEBUG')
            ->toContain('APP_KEY')
            ->toContain('MAIL_MAILER')
            ->toContain('SESSION_SECURE_COOKIE')
            ->toContain('TRUSTED_PROXIES');
    });

    it('answers 500 in any environment that is not a known non-production one', function (string $environment): void {
        $response = productionRequest(['APP_ENV' => $environment, 'APP_DEBUG' => 'true']);

        expect($response['status'])->toBe(500)
            ->and($response['log'])->toContain('Refusing to start');
    })->with(['prod', 'Production', 'live']);

    it('renders no debug page when APP_DEBUG is the problem', function (): void {
        $response = productionRequest(['APP_DEBUG' => 'true', 'MAIL_MAILER' => 'log']);

        expect($response['status'])->toBe(500)
            ->and($response['log'])->toContain('APP_DEBUG')
            ->and($response['body'])->not->toContain('Refusing to start')
            ->not->toContain('ProductionConfigCheck')
            ->not->toContain('Stack trace')
            ->not->toContain('ignition')
            ->not->toContain(base_path());
    });

    it('never refuses local, testing, staging or development for the same unsafe config', function (string $environment): void {
        $response = productionRequest([
            'APP_ENV' => $environment,
            'APP_DEBUG' => 'true',
            'APP_KEY' => ProductionConfigCheck::PUBLISHED_APP_KEYS[0],
            'MAIL_MAILER' => 'log',
            'SESSION_SECURE_COOKIE' => 'false',
            'TRUSTED_PROXIES' => '*',
        ]);

        expect($response['status'])->toBe(200)
            ->and($response['log'])->not->toContain('Refusing to start');
    })->with(['local', 'testing', 'staging', 'development', 'dev']);
});

describe('production console', function (): void {
    it('still runs artisan commands with an unsafe config', function (string $command): void {
        $process = productionProcess(['artisan', $command, '--no-interaction'], [
            'APP_RUNNING_IN_CONSOLE' => false,
            'APP_DEBUG' => 'true',
            'APP_KEY' => ProductionConfigCheck::PUBLISHED_APP_KEYS[0],
            'MAIL_MAILER' => 'log',
            'SESSION_SECURE_COOKIE' => 'false',
            'TRUSTED_PROXIES' => '*',
        ]);

        expect($process->getExitCode())->toBe(0, $process->getErrorOutput().$process->getOutput())
            ->and($process->getErrorOutput())->not->toContain('Refusing to start');
    })->with(['about', 'migrate:status']);

    it('refuses to start a queue worker with an unsafe config', function (): void {
        $process = productionProcess(['artisan', 'queue:work', '--once', '--stop-when-empty', '--no-interaction'], [
            'APP_RUNNING_IN_CONSOLE' => false,
            'APP_DEBUG' => 'true',
        ]);

        expect($process->getExitCode())->not->toBe(0)
            ->and($process->getErrorOutput().$process->getOutput())->toContain('Refusing to start')->toContain('APP_DEBUG');
    });

    it('starts a queue worker with a clean config', function (): void {
        $process = productionProcess(['artisan', 'queue:work', '--once', '--stop-when-empty', '--no-interaction'], [
            'APP_RUNNING_IN_CONSOLE' => false,
        ]);

        expect($process->getExitCode())->toBe(0, $process->getErrorOutput().$process->getOutput())
            ->and($process->getErrorOutput())->not->toContain('Refusing to start');
    });
});

it('leaves the application in the testing environment', function (): void {
    expect(app()->environment())->toBe('testing')
        ->and(app()->runningInConsole())->toBeTrue();
});

it('refuses SANCTUM_TOKEN_EXPIRATION while idle token expiry is on', function (): void {
    config(['sanctum.expiration' => 43200, 'security.tokens.idle_days' => 90]);

    expect(problemText())->toContain('SANCTUM_TOKEN_EXPIRATION');
});

it('accepts SANCTUM_TOKEN_EXPIRATION once idle token expiry is off', function (): void {
    config(['sanctum.expiration' => 43200, 'security.tokens.idle_days' => 0]);

    expect(problemText())->not->toContain('SANCTUM_TOKEN_EXPIRATION');
});

it('accepts an empty SANCTUM_TOKEN_EXPIRATION with idle token expiry on', function (): void {
    config(['sanctum.expiration' => null, 'security.tokens.idle_days' => 90]);

    expect(problemText())->not->toContain('SANCTUM_TOKEN_EXPIRATION');
});

it('refuses idle models that would have no lifetime at all', function (): void {
    config(['sanctum.expiration' => null, 'security.tokens.idle_days' => 0, 'security.tokens.max_days' => null]);

    expect(problemText())->toContain('customer API tokens would never expire');
});

it('accepts idle expiry off while a cap or sanctum.expiration still ends the token', function (array $config): void {
    config(['sanctum.expiration' => null, 'security.tokens.idle_days' => 0, 'security.tokens.max_days' => null, ...$config]);

    expect(problemText())->not->toContain('never expire');
})->with([
    'max_days' => [['security.tokens.max_days' => 365]],
    'sanctum.expiration' => [['sanctum.expiration' => 43200]],
]);

it('refuses a fixed one-time code', function (): void {
    config(['security.otp.fixed_code' => '000000']);

    expect(problemText())->toContain('OTP_FIXED_CODE');
});

it('accepts an empty fixed one-time code', function (string $value): void {
    config(['security.otp.fixed_code' => $value]);

    expect(ProductionConfigCheck::problems())->toBe([]);
})->with(['', '  ']);

it('refuses the array and null cache stores, which keep no lock or counter across requests', function (string $store): void {
    config(['cache.default' => $store]);

    expect(problemText())->toContain('CACHE_STORE');
})->with(['array', 'null']);

it('accepts a shared cache store', function (string $store): void {
    config(['cache.default' => $store]);

    expect(ProductionConfigCheck::problems())->toBe([]);
})->with(['redis', 'database']);
