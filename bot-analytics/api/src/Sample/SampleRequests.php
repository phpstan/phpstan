<?php declare(strict_types = 1);

namespace App\Sample;

use App\Traffic\Audience;
use App\Traffic\Bot;
use App\Traffic\RequestedFormat;
use App\Traffic\TrafficFilter;
use DateTimeImmutable;

/** Requests that have everything in common. */
final readonly class SampleRequests
{
    public function __construct(
        public DateTimeImmutable $hour,
        public ?Bot $bot,
        public string $page,
        public bool $missing,
        public string $referrer,
        public string $country,
        public RequestedFormat $format,
        public int $count,
    ) {
    }

    public function audience(): Audience
    {
        return $this->bot?->audience() ?? Audience::People;
    }

    public function matches(TrafficFilter $filter): bool
    {
        return ($filter->audience === null || $filter->audience === $this->audience())
            && ($filter->bot === null || $filter->bot === $this->bot)
            && ($filter->page === null || $filter->page === $this->page)
            && ($filter->referrer === null || $filter->referrer === $this->referrer)
            && ($filter->country === null || $filter->country === $this->country)
            && ($filter->format === null || $filter->format === $this->format);
    }
}
