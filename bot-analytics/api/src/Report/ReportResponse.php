<?php declare(strict_types = 1);

namespace App\Report;

use App\Traffic\Interval;

/** Lists are sorted from the most requests. Without a comparison, everything previous is null. */
final readonly class ReportResponse
{
    /**
     * @param list<AudienceResponse> $audiences all of them, also those without requests
     * @param list<BotResponse> $bots
     * @param list<CountResponse> $pages
     * @param list<CountResponse> $missingPages
     * @param list<CountResponse> $referrers
     * @param list<CountResponse> $countries
     * @param list<CountResponse> $formats
     */
    public function __construct(
        public PeriodResponse $period,
        public ?PeriodResponse $comparedPeriod,
        public Interval $interval,
        public array $audiences,
        public array $bots,
        public array $pages,
        public array $missingPages,
        public array $referrers,
        public array $countries,
        public array $formats,
    ) {
    }
}
