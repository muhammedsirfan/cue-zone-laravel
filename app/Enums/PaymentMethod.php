<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * How a subscription payment was made. Phase 1 records the manual ones by hand;
 * `Gateway` is written by the payment gateway in a later phase.
 */
enum PaymentMethod: string
{
    case BankTransfer = 'bank_transfer';
    case Cash = 'cash';
    case Cheque = 'cheque';
    case Card = 'card';
    case Gateway = 'gateway';

    /**
     * The methods a Super Admin may record by hand.
     *
     * @return list<self>
     */
    public static function manual(): array
    {
        return [self::BankTransfer, self::Cash, self::Cheque, self::Card];
    }

    public function label(): string
    {
        return match ($this) {
            self::BankTransfer => 'Bank transfer',
            self::Cash => 'Cash',
            self::Cheque => 'Cheque',
            self::Card => 'Card at office',
            self::Gateway => 'Online (gateway)',
        };
    }
}
