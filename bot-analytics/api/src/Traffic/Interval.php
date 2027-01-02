<?php declare(strict_types = 1);

namespace App\Traffic;

/** How much time one column of the chart covers. */
enum Interval: string
{
    case Hour = 'hour';
    case Day = 'day';
    case Week = 'week';

    public static function forDays(int $days): self
    {
        return match (true) {
            $days <= 2 => self::Hour,
            $days <= 92 => self::Day,
            default => self::Week,
        };
    }

    public function hours(): int
    {
        return match ($this) {
            self::Hour => 1,
            self::Day => 24,
            self::Week => 7 * 24,
        };
    }
}
