<?php declare(strict_types = 1);

namespace App\Payment;

enum PaymentPurpose: string
{
    case OneTime = 'one-time';
    case FirstPeriod = 'first-period';
    case Renewal = 'renewal';
    /** An upgrade: the rest of the period, less what was already paid for it. */
    case Change = 'change';

    public function startsSponsorship(): bool
    {
        return $this === self::OneTime || $this === self::FirstPeriod;
    }
}
