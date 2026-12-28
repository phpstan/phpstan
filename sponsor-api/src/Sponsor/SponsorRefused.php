<?php declare(strict_types = 1);

namespace App\Sponsor;

use DomainException;

/** The sponsor is in a state that does not allow what was asked for. */
final class SponsorRefused extends DomainException
{
}
