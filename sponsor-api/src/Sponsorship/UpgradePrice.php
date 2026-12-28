<?php declare(strict_types = 1);

namespace App\Sponsorship;

use App\Vat\Price;
use DateTimeImmutable;

/** What an upgrade costs now. */
final readonly class UpgradePrice
{
    /** @param int $unused what the sponsor paid for the rest of the period, in euro cents without VAT. The price is already lower by it. */
    public function __construct(public Price $price, public int $unused, public DateTimeImmutable $paidUntil)
    {
    }
}
