<?php declare(strict_types = 1);

namespace App\Report;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\Serialize;
use Symfony\Component\Routing\Attribute\Route;

/** Everything one page of the dashboard shows. */
#[AsController]
final readonly class ReportController
{
    public function __construct(private ReportRepository $reports)
    {
    }

    #[Route('/api/report', name: 'report', methods: ['GET'], format: 'json')]
    #[Serialize]
    public function __invoke(
        #[MapQueryString(validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)]
        ReportQuery $query,
    ): ReportResponse {
        return $this->reports->get($query);
    }
}
