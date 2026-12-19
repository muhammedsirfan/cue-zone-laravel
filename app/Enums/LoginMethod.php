<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * How the users of one panel prove who they are, chosen on the panel enum
 * ({@see \App\Contracts\Panel::loginMethod()}).
 */
enum LoginMethod: string
{
    case Password = 'password';
    case EmailCode = 'email_code';
    case PasswordAndEmailCode = 'password_and_email_code';

    /** Whether the password form signs this panel's users in. */
    public function usesPassword(): bool
    {
        return $this !== self::EmailCode;
    }

    /** Whether the user's address is mailed a code at the sign-in form. */
    public function signsInWithCode(): bool
    {
        return $this === self::EmailCode;
    }

    /** Whether a correct password still leaves the session waiting for a mailed code. */
    public function needsCodeAfterPassword(): bool
    {
        return $this === self::PasswordAndEmailCode;
    }
}
