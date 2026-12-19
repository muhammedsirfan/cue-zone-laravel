<?php

declare(strict_types=1);

namespace App\Contracts;

use BackedEnum;

/**
 * What a one-time code is for. A code only verifies for the purpose it was
 * issued for, so a sign-in code can never confirm a password reset.
 *
 * The foundation's cases are in {@see \App\Enums\OtpPurposeEnum}; a project adds
 * its own enum implementing this contract, backed by a string.
 */
interface OtpPurpose extends BackedEnum {}
