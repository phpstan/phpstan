<?php declare(strict_types = 1);

namespace App\Listing;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class LogoPayload
{
    /** @param string $content of an SVG or PNG file in Base64 */
    public function __construct(
        // 2 MB in Base64. AWS Lambda accepts requests of 6 MB.
        #[Assert\Length(max: 2_800_000)]
        public string $content,
    )
    {
    }
}
