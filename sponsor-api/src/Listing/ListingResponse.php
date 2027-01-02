<?php declare(strict_types = 1);

namespace App\Listing;

use DateTimeImmutable;

final readonly class ListingResponse
{
    /**
     * @param ?ListingDetails $details null when the sponsor is not listed
     * @param ?DateTimeImmutable $logoSentAt null when we have no logo
     */
    public function __construct(public ?ListingDetails $details, public ?DateTimeImmutable $logoSentAt)
    {
    }
}
