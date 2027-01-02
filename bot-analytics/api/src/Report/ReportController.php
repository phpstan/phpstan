<?php declare(strict_types = 1);

namespace App\Report;

use App\Traffic\Period;
use App\Traffic\TrafficRepository;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\Serialize;
use Symfony\Component\Routing\Attribute\Route;

/** Everything one page of the dashboard shows. */
#[AsController]
final readonly class ReportController
{
    public function __construct(
        private TrafficRepository $traffic,
        private ReportBuilder $reports,
        private ClockInterface $clock,
    ) {
    }

    #[Route('/api/report', name: 'report', methods: ['GET'], format: 'json')]
    #[Serialize]
    public function __invoke(
        #[MapQueryString(validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)]
        ReportQuery $query,
    ): ReportResponse {
        $period = Period::ofDays($query->from, $query->to, $this->clock->now());
        $compared = $period->comparedTo($query->compare);
        $counts = $this->traffic->count($query->filter(), $period, ...($compared === null ? [] : [$compared]));

        return $this->reports->build($period, $counts[0], $compared, $counts[1] ?? null);
    }
}
