<?php declare(strict_types = 1);

namespace App\Traffic;

/** Requests in one period, counted by everything the dashboard shows. */
final readonly class TrafficCounts
{
    /**
     * @param array<value-of<Audience>, list<int>> $series in every interval of the period; an audience without requests may be missing
     * @param array<value-of<Bot>, int> $bots
     * @param array<string, int> $pages
     * @param array<string, int> $missingPages paths answered with 404
     * @param array<string, int> $referrers of people only, because bots have none; hosts of other websites, or an empty string when unknown
     * @param array<string, int> $countries ISO 3166-1 alpha-2
     * @param array<value-of<RequestedFormat>, int> $formats
     */
    public function __construct(
        public array $series = [],
        public array $bots = [],
        public array $pages = [],
        public array $missingPages = [],
        public array $referrers = [],
        public array $countries = [],
        public array $formats = [],
    ) {
    }
}
