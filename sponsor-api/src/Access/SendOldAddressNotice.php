<?php declare(strict_types = 1);

namespace App\Access;

final readonly class SendOldAddressNotice
{
    /** @param string $detailsId the details with the old address */
    public function __construct(public string $detailsId)
    {
    }
}
