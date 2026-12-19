<?php

declare(strict_types=1);

use App\Contracts\SmsTransport;
use App\Support\ProjectConfig;
use App\Support\Sms\FakeSmsTransport;
use App\Support\Sms\LogSmsTransport;
use App\Support\Sms\NullSmsTransport;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Tests\Fixtures\GatewaySmsTransport;

function bindSmsDriver(string $driver, array $drivers = []): void
{
    config(['sms.driver' => $driver, 'sms.drivers' => [...config('sms.drivers'), ...$drivers]]);
    app()->forgetInstance(SmsTransport::class);
}

it('resolves the log driver when it is selected', function (): void {
    bindSmsDriver('log');

    expect(app(SmsTransport::class))->toBeInstanceOf(LogSmsTransport::class);
});

it('records every message on the fake driver and asserts on them', function (): void {
    bindSmsDriver('fake');
    $sms = app(SmsTransport::class);

    $result = $sms->send('+15550100', 'Hello');

    expect($sms)->toBeInstanceOf(FakeSmsTransport::class)
        ->and($result->accepted)->toBeTrue()
        ->and($result->providerId)->toBe('fake-1')
        ->and($sms->sent)->toBe([['to' => '+15550100', 'text' => 'Hello']]);

    $sms->assertSentTo('+15550100', 'Hello');
    $sms->assertNothingSentTo('+15550199');
});

it('keeps one fake instance so a test can inspect what the app sent', function (): void {
    bindSmsDriver('fake');

    app(SmsTransport::class)->send('+15550100', 'Hi');

    expect(app(SmsTransport::class)->sent)->toHaveCount(1);
});

it('reports a failure from the fake driver', function (): void {
    bindSmsDriver('fake');
    $sms = app(SmsTransport::class);
    $sms->failWith = 'carrier rejected';

    $result = $sms->send('+15550100', 'Hello');

    expect($result->accepted)->toBeFalse()
        ->and($result->providerId)->toBeNull()
        ->and($result->error)->toBe('carrier rejected');
});

it('masks digit runs and the number in the log driver', function (): void {
    bindSmsDriver('log');
    Log::spy();

    $result = app(SmsTransport::class)->send('+15550123456', 'Your code is 482913, valid 10 minutes. Ref 1234.');

    expect($result->accepted)->toBeTrue();

    Log::shouldHaveReceived('info')->withArgs(function (string $message, array $context): bool {
        $logged = json_encode($context);

        return $message === 'sms.sent'
            && ! str_contains($logged, '482913')
            && ! str_contains($logged, '1234')
            && ! str_contains($logged, '15550123456')
            && str_contains($context['text'], 'valid 10 minutes');
    })->once();
});

function loggedSms(string $to, string $text): array
{
    bindSmsDriver('log');
    $context = [];
    Log::spy();
    app(SmsTransport::class)->send($to, $text);
    Log::shouldHaveReceived('info')->withArgs(function (string $message, array $logged) use (&$context): bool {
        $context = $logged;

        return true;
    })->once();

    return $context;
}

it('masks codes split by spaces, dashes or dots', function (string $code): void {
    expect(loggedSms('+15550123456', "Code {$code} expires")['text'])->toBe('Code ****** expires');
})->with(['482 913', '48-29-13', '4829.13', '4829']);

it('masks alphanumeric codes that contain two digits', function (string $code): void {
    expect(loggedSms('+15550123456', "Code {$code} expires")['text'])->toBe('Code ****** expires');
})->with(['A7K9Q2', 'x1y2', 'AB12CD']);

it('leaves ordinary words, short numbers and one-digit tokens alone', function (): void {
    $text = 'Hello there, your table 12 is ready at 7pm on floor B4 in room 3';

    expect(loggedSms('+15550123456', $text)['text'])->toBe($text);
});

it('keeps only the plus sign and the last two characters of the number', function (string $number, string $logged): void {
    expect(loggedSms($number, 'x')['to'])->toBe($logged);
})->with([
    'with plus' => ['+15550123', '+****23'],
    'without plus' => ['15550123', '****23'],
]);

it('masks Arabic-Indic digit runs in the log driver', function (): void {
    bindSmsDriver('log');
    Log::spy();

    app(SmsTransport::class)->send('+15550123456', 'رمزك ٤٨٢٩١٣');

    Log::shouldHaveReceived('info')->withArgs(fn (string $message, array $context): bool => ! str_contains($context['text'], '٤٨٢٩١٣'))->once();
});

it('resolves a driver a project registers in config/project/integrations.php', function (): void {
    config(['project.integrations.sms.drivers' => ['acme' => GatewaySmsTransport::class]]);
    ProjectConfig::merge(app('config'));
    bindSmsDriver('acme');

    expect(config('sms.drivers'))->toHaveKeys(['log', 'fake', 'acme'])
        ->and(app(SmsTransport::class))->toBeInstanceOf(GatewaySmsTransport::class);
});

it('throws at resolve for an unknown driver', function (): void {
    bindSmsDriver('nope');

    expect(fn () => app(SmsTransport::class))->toThrow(InvalidArgumentException::class, 'nope');
});

it('throws InvalidArgumentException for a registered driver whose class does not exist', function (): void {
    bindSmsDriver('ghost', ['ghost' => 'App\\Support\\Sms\\MissingTransport']);

    expect(fn () => app(SmsTransport::class))
        ->toThrow(InvalidArgumentException::class, 'sms.drivers.ghost');
});

it('throws at resolve for a driver that does not implement the contract', function (): void {
    bindSmsDriver('broken', ['broken' => stdClass::class]);

    expect(fn () => app(SmsTransport::class))->toThrow(InvalidArgumentException::class, 'broken');
});

it('fails every send on the none driver without throwing or logging', function (): void {
    bindSmsDriver('none');
    Log::spy();

    $result = app(SmsTransport::class)->send('+15550123456', 'Your code is 482913');

    expect(app(SmsTransport::class))->toBeInstanceOf(NullSmsTransport::class)
        ->and($result->accepted)->toBeFalse()
        ->and($result->providerId)->toBeNull()
        ->and($result->error)->toBe('SMS is not configured');

    Log::shouldNotHaveReceived('info');
});

it('defaults the driver to none when SMS_DRIVER is unset', function (): void {
    $previous = getenv('SMS_DRIVER');

    try {
        unset($_SERVER['SMS_DRIVER'], $_ENV['SMS_DRIVER']);
        putenv('SMS_DRIVER');

        expect((require config_path('sms.php'))['driver'])->toBe('none');
    } finally {
        if ($previous !== false) {
            $_SERVER['SMS_DRIVER'] = $_ENV['SMS_DRIVER'] = $previous;
            putenv("SMS_DRIVER={$previous}");
        }
    }
});

it('fails assertSentTo when nothing was sent', function (): void {
    $sms = new FakeSmsTransport;

    expect(fn () => $sms->assertSentTo('+15550100'))
        ->toThrow(PHPUnit\Framework\AssertionFailedError::class, 'No SMS was sent to +15550100.');
});

it('fails assertSentTo for another recipient or another text', function (): void {
    $sms = new FakeSmsTransport;
    $sms->send('+15550100', 'Hello');

    expect(fn () => $sms->assertSentTo('+15550199'))->toThrow(PHPUnit\Framework\AssertionFailedError::class)
        ->and(fn () => $sms->assertSentTo('+15550100', 'Bye'))
        ->toThrow(PHPUnit\Framework\AssertionFailedError::class, 'with that text');

    $sms->assertSentTo('+15550100');
});

it('fails assertNothingSentTo after a send to that number', function (): void {
    $sms = new FakeSmsTransport;
    $sms->assertNothingSentTo('+15550100');
    $sms->send('+15550100', 'Hello');

    expect(fn () => $sms->assertNothingSentTo('+15550100'))
        ->toThrow(PHPUnit\Framework\AssertionFailedError::class, 'An SMS was sent to +15550100.');
});

it('never writes the raw number or code anywhere in the logged record', function (): void {
    bindSmsDriver('log');
    $records = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$records): void {
        $records[] = ['level' => $event->level, 'message' => $event->message, 'context' => $event->context];
    });

    app(SmsTransport::class)->send('+15550123456', 'Code 482913 or A7K9Q2 for +15550123456');

    $sms = array_values(array_filter($records, fn (array $record): bool => $record['message'] === 'sms.sent'));
    $dump = json_encode($records, JSON_UNESCAPED_UNICODE);

    expect($sms)->toHaveCount(1)
        ->and($dump)->not->toContain('482913')
        ->and($dump)->not->toContain('A7K9Q2')
        ->and($dump)->not->toContain('15550123456')
        ->and($dump)->not->toContain('5550123')
        ->and($sms[0]['context']['to'])->toBe('+****56');
});
