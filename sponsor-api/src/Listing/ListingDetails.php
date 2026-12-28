<?php declare(strict_types = 1);

namespace App\Listing;

use Symfony\Component\Validator\Constraints as Assert;

/** What BACKERS.md says about the sponsor. */
final readonly class ListingDetails
{
    public function __construct(
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: 100)]
        public string $name,
        #[Assert\NotBlank(allowNull: true)]
        #[Assert\Url(protocols: ['http', 'https'], requireTld: true)]
        #[Assert\Length(max: 500)]
        public ?string $url,
    )
    {
    }
}
