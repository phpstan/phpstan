<?php declare(strict_types = 1);

namespace App\Sponsorship;

use DateTimeImmutable;
use Patchlevel\Hydrator\Normalizer\ObjectNormalizer;

/** The time one payment covers. The next period starts at the moment this one ends. */
#[ObjectNormalizer]
final readonly class Period
{
    public function __construct(public DateTimeImmutable $start, public DateTimeImmutable $end)
    {
    }
}
