<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Support\Sms\SmsResult;

/**
 * Sends one text message. A project registers its real driver in
 * `config/project/integrations.php` under `sms.drivers` and selects it with
 * `SMS_DRIVER`; the foundation ships `log`, `fake` and `none`.
 */
interface SmsTransport
{
    /** @param  string  $toE164  The recipient in E.164 form, for example `+15550100`. */
    public function send(string $toE164, string $text): SmsResult;
}
