<?php declare(strict_types = 1);

namespace App\Traffic;

/** Null does not filter. An empty referrer means requests without one. */
final readonly class TrafficFilter
{
    public function __construct(
        public ?Audience $audience = null,
        public ?Bot $bot = null,
        public ?string $page = null,
        public ?string $referrer = null,
        public ?string $country = null,
        public ?RequestedFormat $format = null,
    ) {
    }
}
