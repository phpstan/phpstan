<?php declare(strict_types = 1);

namespace App\Sponsorship;

enum Frequency: string
{
    case Monthly = 'monthly';
    case Annual = 'annual';

    public function months(): int
    {
        return match ($this) {
            self::Monthly => 1,
            self::Annual => 12,
        };
    }
}
