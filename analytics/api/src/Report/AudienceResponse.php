<?php declare(strict_types = 1);

namespace App\Report;

use App\Traffic\Audience;

/** The series have one number for each interval of their period. */
final readonly class AudienceResponse
{
    /**
     * @param list<int> $series
     * @param list<int>|null $previousSeries
     */
    public function __construct(
        public Audience $audience,
        public int $requests,
        public ?int $previous,
        public array $series,
        public ?array $previousSeries,
    ) {
    }
}
