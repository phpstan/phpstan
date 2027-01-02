<?php declare(strict_types = 1);

namespace App\Traffic;

use AsyncAws\Athena\AthenaClient;
use AsyncAws\Athena\Enum\QueryExecutionState;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class AthenaTrafficRepository implements TrafficRepository
{
    private const int CHECK_EVERY_MICROSECONDS = 200_000;

    /** API Gateway gives up after 30 seconds. */
    private const int MAX_CHECKS = 120;

    public function __construct(
        private AthenaClient $athena,
        #[Autowire(env: 'ATHENA_WORKGROUP')]
        private string $workGroup,
    ) {
    }

    public function count(TrafficFilter $filter, Period ...$periods): array
    {
        $queries = [];
        foreach ($periods as $period) {
            $queries[] = [$period, $this->start(TrafficQuery::sql($period, $filter))];
        }

        $counts = [];
        foreach ($queries as [$period, $id]) {
            $this->wait($id);
            $counts[] = TrafficCounter::count($period, $this->rows($id));
        }

        return $counts;
    }

    private function start(string $sql): string
    {
        return $this->athena->startQueryExecution(['QueryString' => $sql, 'WorkGroup' => $this->workGroup])->getQueryExecutionId()
            ?? throw new RuntimeException('Athena did not start the query.');
    }

    private function wait(string $id): void
    {
        for ($i = 0; $i < self::MAX_CHECKS; $i++) {
            $status = $this->athena->getQueryExecution(['QueryExecutionId' => $id])->getQueryExecution()?->getStatus();
            switch ($status?->getState()) {
                case QueryExecutionState::SUCCEEDED:
                    return;
                case QueryExecutionState::FAILED:
                case QueryExecutionState::CANCELLED:
                    throw new RuntimeException(sprintf('Athena query %s failed: %s', $id, $status->getStateChangeReason() ?? 'no reason'));
                default:
                    usleep(self::CHECK_EVERY_MICROSECONDS);
            }
        }

        throw new RuntimeException(sprintf('Athena query %s takes too long.', $id));
    }

    /** @return iterable<TrafficRow> */
    private function rows(string $id): iterable
    {
        foreach ($this->athena->getQueryResults(['QueryExecutionId' => $id]) as $row) {
            // the first one has the names of the columns
            if ($row->getData()[0]->getVarCharValue() !== 'dimension') {
                [$dimension, $value, $position, $requests] = array_map(static fn ($cell) => $cell->getVarCharValue() ?? '', $row->getData());

                yield new TrafficRow(Dimension::from($dimension), $value, (int) $position, (int) $requests);
            }
        }
    }
}
