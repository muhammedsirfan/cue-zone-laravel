<?php

declare(strict_types=1);

use App\Enums\OtpChannelEnum;
use App\Enums\OtpPurposeEnum;
use App\Models\Customer;
use App\Models\OneTimeCode;
use App\Models\User;
use App\Support\Otp\OtpService;
use App\Support\Privacy\CustomerEraser;
use App\Support\Privacy\Sources\OneTimeCodeSource;
use App\Support\Privacy\UserEraser;

function sendEmailCodeTo(string $address, OtpPurposeEnum $purpose = OtpPurposeEnum::SignIn): void
{
    app(OtpService::class)->send($purpose, OtpChannelEnum::Email, $address, deliver: false);
}

it('is registered with both erasers', function (): void {
    expect(config('privacy.sources'))->toContain(OneTimeCodeSource::class)
        ->and(config('mobile.erasers'))->toContain(OneTimeCodeSource::class);
});

it('deletes a staff member\'s codes, of every purpose, by the hash of their address', function (): void {
    $user = User::factory()->create(['email' => 'Staff@Example.test']);
    sendEmailCodeTo('staff@example.test');
    $this->travel(46)->seconds();
    sendEmailCodeTo('staff@example.test', OtpPurposeEnum::Verify);
    sendEmailCodeTo('other@example.test');

    expect(OneTimeCodeSource::countPersonalData($user))->toBe(2);

    $report = app(UserEraser::class)->erase($user);

    expect(OneTimeCode::query()->count())->toBe(1)
        ->and($report->counts['one_time_codes'])->toBe(2);
});

it('deletes a customer\'s codes before their address is overwritten', function (): void {
    $customer = Customer::factory()->create(['email' => 'cust@example.test']);
    sendEmailCodeTo('cust@example.test');
    sendEmailCodeTo('other@example.test');

    $dry = app(CustomerEraser::class)->erase($customer, dryRun: true);
    expect($dry->counts['one_time_codes'])->toBe(1)->and(OneTimeCode::query()->count())->toBe(2);

    $report = app(CustomerEraser::class)->erase($customer);

    expect($report->counts['one_time_codes'])->toBe(1)
        ->and(OneTimeCode::query()->count())->toBe(1);
});

it('is idempotent', function (): void {
    $user = User::factory()->create(['email' => 'staff@example.test']);
    sendEmailCodeTo('staff@example.test');

    expect(OneTimeCodeSource::erasePersonalData($user))->toBe(1)
        ->and(OneTimeCodeSource::erasePersonalData($user))->toBe(0);
});
