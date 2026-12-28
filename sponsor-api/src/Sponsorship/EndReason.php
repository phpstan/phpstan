<?php declare(strict_types = 1);

namespace App\Sponsorship;

enum EndReason: string
{
    case Cancelled = 'cancelled';
    case NotPaid = 'not-paid';
    case DisputeLost = 'dispute-lost';
}
