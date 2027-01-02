<?php declare(strict_types = 1);

namespace App\Sample;

use App\Traffic\Period;
use App\Traffic\TrafficCounts;
use App\Traffic\TrafficFilter;
use App\Traffic\TrafficRepository;
use DateTimeImmutable;

/** Made-up numbers for development and tests, where there is no Athena. The same day always has the same ones. */
final readonly class SampleTrafficRepository implements TrafficRepository
{
    public function __construct(private SampleTraffic $traffic)
    {
    }

    public function count(TrafficFilter $filter, Period ...$periods): array
    {
        return array_map(fn (Period $period) => $this->countPeriod($period, $filter), array_values($periods));
    }

    private function countPeriod(Period $period, TrafficFilter $filter): TrafficCounts
    {
        $none = array_map(static fn (DateTimeImmutable $start) => 0, $period->intervalStarts());
        $secondsInInterval = $period->interval()->hours() * 3600;
        $series = $bots = $pages = $missingPages = $referrers = $countries = $formats = [];

        foreach ($this->requests($period, $filter) as $requests) {
            $count = $requests->count;
            $audience = $requests->audience()->value;
            $interval = intdiv($requests->hour->getTimestamp() - $period->start->getTimestamp(), $secondsInInterval);
            $series[$audience] ??= $none;
            $series[$audience][$interval] = ($series[$audience][$interval] ?? 0) + $count;

            if ($requests->bot === null) {
                $referrers[$requests->referrer] = ($referrers[$requests->referrer] ?? 0) + $count;
            } else {
                $bots[$requests->bot->value] = ($bots[$requests->bot->value] ?? 0) + $count;
            }
            if ($requests->missing) {
                $missingPages[$requests->page] = ($missingPages[$requests->page] ?? 0) + $count;
            } else {
                $pages[$requests->page] = ($pages[$requests->page] ?? 0) + $count;
            }
            $countries[$requests->country] = ($countries[$requests->country] ?? 0) + $count;
            $formats[$requests->format->value] = ($formats[$requests->format->value] ?? 0) + $count;
        }

        return new TrafficCounts(array_map(array_values(...), $series), $bots, $pages, $missingPages, $referrers, $countries, $formats);
    }

    /** @return iterable<SampleRequests> */
    private function requests(Period $period, TrafficFilter $filter): iterable
    {
        for ($day = $period->start; $day < $period->end; $day = $day->modify('+1 day')) {
            foreach ($this->traffic->on($day) as $requests) {
                if ($requests->hour < $period->end && $requests->matches($filter)) {
                    yield $requests;
                }
            }
        }
    }
}
