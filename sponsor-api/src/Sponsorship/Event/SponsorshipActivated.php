<?php declare(strict_types = 1);

namespace App\Sponsorship\Event;

use App\Sponsorship\Period;
use Patchlevel\EventSourcing\Attribute\Event;

/** The first payment arrived, or it will arrive by bank transfer. A one-time payment covers no period. */
#[Event('sponsorship.activated')]
final readonly class SponsorshipActivated
{
    public function __construct(public ?Period $period)
    {
    }
}
