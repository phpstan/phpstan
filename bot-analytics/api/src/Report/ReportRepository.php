<?php declare(strict_types = 1);

namespace App\Report;

use App\Traffic\Period;
use App\Traffic\TrafficRepository;
use Psr\Clock\ClockInterface;

final readonly class ReportRepository
{
    public function __construct(
        private TrafficRepository $traffic,
        private ReportBuilder $reports,
        private ClockInterface $clock,
    ) {
    }

    public function get(ReportQuery $query): ReportResponse
    {
        $period = Period::ofDays($query->from, $query->to, $this->clock->now());
        $compared = $period->comparedTo($query->compare);
        $counts = $this->traffic->count($query->filter(), $period, ...($compared === null ? [] : [$compared]));

        return $this->reports->build($period, $counts[0], $compared, $counts[1] ?? null);
    }
}
