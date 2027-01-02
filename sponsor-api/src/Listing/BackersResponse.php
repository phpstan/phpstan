<?php declare(strict_types = 1);

namespace App\Listing;

final readonly class BackersResponse
{
    /** @param list<BackerResponse> $backers the ones who have been sponsoring the longest first */
    public function __construct(public array $backers)
    {
    }
}
