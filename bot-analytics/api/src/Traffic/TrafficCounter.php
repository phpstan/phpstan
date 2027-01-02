<?php declare(strict_types = 1);

namespace App\Traffic;

/** Puts together the result of TrafficQuery. */
final readonly class TrafficCounter
{
    /** @param iterable<TrafficRow> $rows */
    public static function count(Period $period, iterable $rows): TrafficCounts
    {
        $series = $bots = $pages = $missingPages = $referrers = $countries = $formats = [];
        foreach ($rows as $row) {
            match ($row->dimension) {
                Dimension::Series => $series[Audience::from($row->value)->value][$row->position] = $row->requests,
                Dimension::Bots => $bots[Bot::from($row->value)->value] = $row->requests,
                Dimension::Pages => $pages[$row->value] = $row->requests,
                Dimension::MissingPages => $missingPages[$row->value] = $row->requests,
                Dimension::Referrers => $referrers[$row->value] = $row->requests,
                Dimension::Countries => $countries[$row->value] = $row->requests,
                Dimension::Formats => $formats[RequestedFormat::from($row->value)->value] = $row->requests,
            };
        }

        $none = array_map(static fn () => 0, $period->intervalStarts());

        return new TrafficCounts(
            array_map(static fn (array $requests) => array_values(array_replace($none, $requests)), $series),
            $bots,
            $pages,
            $missingPages,
            $referrers,
            $countries,
            $formats,
        );
    }
}
