<?php declare(strict_types = 1);

namespace App\Vat;

use DateTimeImmutable;

/** Whether to tell a sponsor that the next payment will be the first one with VAT. */
final readonly class VatNotice
{
    /** VIES may still answer in the days before that. */
    private const string LATEST = '-7 days';

    public static function isDue(VatTreatment $charged, VatTreatment $next, ViesAnswer $vies, DateTimeImmutable $renewsOn, DateTimeImmutable $now): bool
    {
        return $next->rate() > $charged->rate()
            && ($vies === ViesAnswer::NotRegistered || $now >= $renewsOn->modify(self::LATEST));
    }
}
