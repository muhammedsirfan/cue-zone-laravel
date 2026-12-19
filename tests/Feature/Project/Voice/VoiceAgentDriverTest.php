<?php

declare(strict_types=1);

use App\Contracts\VoiceAgentDriver;
use App\Support\Voice\FakeVoiceDriver;
use App\Support\Voice\LogVoiceDriver;
use App\Support\Voice\OffVoiceDriver;
use App\Support\Voice\VoiceEventType;
use Illuminate\Support\Facades\Log;

function voiceDriver(string $name): VoiceAgentDriver
{
    config(['project.voice.driver' => $name]);
    app()->forgetInstance(VoiceAgentDriver::class);

    return app(VoiceAgentDriver::class);
}

it('keeps AI voice off unless a driver is chosen', function (): void {
    $driver = app(VoiceAgentDriver::class);

    expect($driver)->toBeInstanceOf(OffVoiceDriver::class)
        ->and($driver->isAvailable())->toBeFalse()
        ->and($driver->testIncoming('line-1')->ok)->toBeFalse();
});

it('resolves the driver named by VOICE_DRIVER', function (string $name, string $class): void {
    expect(voiceDriver($name))->toBeInstanceOf($class);
})->with([
    ['off', OffVoiceDriver::class],
    ['log', LogVoiceDriver::class],
    ['fake', FakeVoiceDriver::class],
]);

it('fails loudly on an unknown driver', function (): void {
    voiceDriver('nonexistent');
})->throws(InvalidArgumentException::class, 'VOICE_DRIVER `nonexistent`');

it('records actions on the fake driver and can be made to fail', function (): void {
    /** @var FakeVoiceDriver $driver */
    $driver = voiceDriver('fake');

    expect($driver->testOutgoing('line-1', '+971500000001')->ok)->toBeTrue();
    $driver->assertCalled('testOutgoing');

    $driver->failWith = 'Line busy';
    expect($driver->checkLineHealth('line-1')->error)->toBe('Line busy');
});

it('parses platform events into QUE ZONE events', function (): void {
    $event = voiceDriver('fake')->parseEvent(['type' => 'call_ended', 'call_ref' => 'c-1'], []);

    expect($event?->type)->toBe(VoiceEventType::CallEnded)
        ->and($event?->callRef)->toBe('c-1')
        ->and(voiceDriver('fake')->parseEvent(['type' => 'nonsense'], []))->toBeNull();
});

it('never writes full phone numbers or ownership codes to the log', function (): void {
    Log::spy();

    voiceDriver('log')->sendOwnershipCode('+971501234567', '482913');

    Log::shouldHaveReceived('info')->withArgs(
        fn (string $message, array $context): bool => $message === 'voice.send_ownership_code'
            && $context === ['number' => '+****67'],
    );
});
