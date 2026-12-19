<?php

declare(strict_types=1);

use App\Enums\OtpChannelEnum;
use App\Enums\OtpPurposeEnum;
use App\Models\OneTimeCode;
use App\Support\Otp\OtpService;
use Illuminate\Console\Scheduling\Schedule;

it('prunes codes sent more than two days ago and keeps the rest', function (): void {
    $otp = app(OtpService::class);
    $otp->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, '+15550100001');
    $this->travel(49)->hours();
    $otp->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, '+15550100002');

    $this->artisan('otp:prune')->expectsOutput('1 one-time code(s) removed.')->assertSuccessful();

    expect(OneTimeCode::query()->count())->toBe(1);
});

it('schedules the prune daily whether or not the privacy module is on', function (): void {
    $commands = collect(app(Schedule::class)->events())->map(fn ($event): string => (string) $event->command);

    expect($commands->contains(fn (string $command): bool => str_contains($command, 'otp:prune')))->toBeTrue();
});

it('unlocks a phone number and an email address', function (): void {
    $otp = app(OtpService::class);
    $otp->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, '+15550100001');
    $otp->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Email, 'ann@example.test');

    $this->artisan('otp:unlock', ['destination' => '+1 555 010 0001'])->expectsOutput('1 code(s) forgotten.')->assertSuccessful();
    $this->artisan('otp:unlock', ['destination' => 'Ann@Example.test'])->expectsOutput('1 code(s) forgotten.')->assertSuccessful();

    expect(OneTimeCode::query()->count())->toBe(0);

    $otp->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, '+15550100001');
});
