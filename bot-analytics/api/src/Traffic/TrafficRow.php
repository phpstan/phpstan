<?php declare(strict_types = 1);

namespace App\Traffic;

/** One row of the result of TrafficQuery. */
final readonly class TrafficRow
{
    /** @param int $position of the interval in the period, only in a series */
    public function __construct(public Dimension $dimension, public string $value, public int $position, public int $requests)
    {
    }
}
