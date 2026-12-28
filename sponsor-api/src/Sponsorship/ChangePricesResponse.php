<?php declare(strict_types = 1);

namespace App\Sponsorship;

use App\Vat\Price;

final readonly class ChangePricesResponse
{
    /** @param ?UpgradePrice $now null when the change waits for the renewal */
    public function __construct(public ?UpgradePrice $now, public Price $renewal)
    {
    }
}
