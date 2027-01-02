<?php declare(strict_types = 1);

namespace App\Sponsor;

use App\Vat\Price;

final readonly class BillingSavedResponse
{
    /** @param ?Price $renewal what the next payment of the sponsorship will be with these details, null when it does not renew */
    public function __construct(public ?Price $renewal)
    {
    }
}
