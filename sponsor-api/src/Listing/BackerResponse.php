<?php declare(strict_types = 1);

namespace App\Listing;

use App\Sponsorship\Tier;

final readonly class BackerResponse
{
    public function __construct(public Tier $tier, public string $name, public ?string $url)
    {
    }
}
