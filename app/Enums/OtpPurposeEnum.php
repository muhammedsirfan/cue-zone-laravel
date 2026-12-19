<?php

declare(strict_types=1);

namespace App\Enums;

use App\Contracts\OtpPurpose;

enum OtpPurposeEnum: string implements OtpPurpose
{
    case SignIn = 'sign_in';
    case Verify = 'verify';
    case SignInStep = 'sign_in_step';
    case ConfirmAction = 'confirm_action';
}
