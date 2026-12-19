<?php

declare(strict_types=1);

namespace App\Support\Captcha;

enum CaptchaVerdict: string
{
    case Passed = 'passed';
    case Missing = 'missing';
    case Wrong = 'wrong';
    case Expired = 'expired';
}
