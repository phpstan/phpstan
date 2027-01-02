<?php declare(strict_types = 1);

namespace App\Report;

final readonly class CountResponse
{
    public function __construct(
        public string $value,
        public int $requests,
        public ?int $previous,
    ) {
    }
}
