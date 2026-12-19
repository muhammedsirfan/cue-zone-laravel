<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\OtpChannelEnum;
use App\Support\Otp\OtpService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Description('Lift the one-time code cooldown and send caps of an email address or phone number')]
#[Signature('otp:unlock {destination : An email address, or a phone number in international form}')]
final class UnlockOtp extends Command
{
    public function handle(OtpService $otp): int
    {
        $destination = (string) $this->argument('destination');
        $channel = str_contains($destination, '@') ? OtpChannelEnum::Email : OtpChannelEnum::Sms;

        $this->info($otp->unlock($channel, $destination).' code(s) forgotten.');

        return self::SUCCESS;
    }
}
