<?php declare(strict_types = 1);

namespace App\Report;

use App\Traffic\Audience;
use App\Traffic\Bot;
use App\Traffic\Period;
use App\Traffic\TrafficCounts;

/** Puts the requests of a period next to those of the compared one. */
final readonly class ReportBuilder
{
    public const int MAX_ROWS = 100;

    public function build(Period $period, TrafficCounts $current, ?Period $comparedPeriod, ?TrafficCounts $previous): ReportResponse
    {
        return new ReportResponse(
            PeriodResponse::of($period),
            $comparedPeriod === null ? null : PeriodResponse::of($comparedPeriod),
            $period->interval(),
            $this->audiences($period, $current, $previous),
            array_map($this->bot(...), $this->rows($current->bots, $previous?->bots)),
            $this->rows($current->pages, $previous?->pages),
            $this->rows($current->missingPages, $previous?->missingPages),
            $this->rows($current->referrers, $previous?->referrers),
            $this->rows($current->countries, $previous?->countries),
            $this->rows($current->formats, $previous?->formats),
        );
    }

    /** @return list<AudienceResponse> */
    private function audiences(Period $period, TrafficCounts $current, ?TrafficCounts $previous): array
    {
        $none = array_map(static fn () => 0, $period->intervalStarts());

        return array_map(static function (Audience $audience) use ($current, $previous, $none): AudienceResponse {
            $series = $current->series[$audience->value] ?? $none;
            $previousSeries = $previous === null ? null : $previous->series[$audience->value] ?? $none;

            return new AudienceResponse(
                $audience,
                array_sum($series),
                $previousSeries === null ? null : array_sum($previousSeries),
                $series,
                $previousSeries,
            );
        }, Audience::cases());
    }

    private function bot(CountResponse $count): BotResponse
    {
        $bot = Bot::from($count->value);

        return new BotResponse($bot, $bot->label(), $bot->operator(), $bot->audience(), $count->requests, $count->previous);
    }

    /**
     * @param array<string, int> $current
     * @param array<string, int>|null $previous
     * @return list<CountResponse>
     */
    private function rows(array $current, ?array $previous): array
    {
        arsort($current);

        $rows = [];
        foreach (array_slice($current, 0, self::MAX_ROWS) as $value => $requests) {
            $rows[] = new CountResponse($value, $requests, $previous === null ? null : $previous[$value] ?? 0);
        }

        return $rows;
    }
}
