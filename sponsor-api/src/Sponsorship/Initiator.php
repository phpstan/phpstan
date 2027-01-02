<?php declare(strict_types = 1);

namespace App\Sponsorship;

enum Initiator: string
{
    case Sponsor = 'sponsor';
    /** Us, in the Stripe Dashboard. */
    case PHPStan = 'phpstan';
}
