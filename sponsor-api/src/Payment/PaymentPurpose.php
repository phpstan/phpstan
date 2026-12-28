<?php declare(strict_types = 1);

namespace App\Payment;

enum PaymentPurpose: string
{
    case OneTime = 'one-time';
    case FirstPeriod = 'first-period';
    case Renewal = 'renewal';
    /** An upgrade, charged for the rest of the period. */
    case Change = 'change';
}
