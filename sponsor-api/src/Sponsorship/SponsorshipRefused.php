<?php declare(strict_types = 1);

namespace App\Sponsorship;

use DomainException;

/** The sponsorship is in a state that does not allow what was asked for. */
final class SponsorshipRefused extends DomainException
{
}
