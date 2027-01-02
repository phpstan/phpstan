<?php declare(strict_types = 1);

namespace App\Athena;

use AsyncAws\Athena\AthenaClient;
use AsyncAws\Athena\Enum\QueryExecutionState;
use AsyncAws\Athena\ValueObject\ColumnInfo;
use AsyncAws\Athena\ValueObject\Datum;
use AsyncAws\Core\Exception\Http\ClientException;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** The IAM role of the function allows only reading, whatever the SQL says. */
final readonly class AthenaRepository
{
    private const float CHECK_EVERY_SECONDS = 0.2;

    public function __construct(
        private AthenaClient $athena,
        private ClockInterface $clock,
        #[Autowire(env: 'ATHENA_WORKGROUP')]
        private string $workGroup,
    ) {
    }

    /** @return string the ID of the query, which is running now */
    public function start(string $sql): string
    {
        try {
            return $this->athena->startQueryExecution(['QueryString' => $sql, 'WorkGroup' => $this->workGroup])->getQueryExecutionId()
                ?? throw new QueryFailed('Athena did not start the query.');
        } catch (ClientException $e) {
            throw new QueryFailed($e->getAwsMessage() ?? $e->getMessage(), previous: $e);
        }
    }

    /** False when it is still running after that time. */
    public function wait(string $id, int $seconds): bool
    {
        $deadline = $this->clock->now()->modify(sprintf('+%d seconds', $seconds));
        do {
            try {
                $status = $this->athena->getQueryExecution(['QueryExecutionId' => $id])->getQueryExecution()?->getStatus();
            } catch (ClientException $e) {
                throw new QueryFailed($e->getAwsMessage() ?? $e->getMessage(), previous: $e);
            }
            switch ($status?->getState()) {
                case QueryExecutionState::SUCCEEDED:
                    return true;
                case QueryExecutionState::FAILED:
                case QueryExecutionState::CANCELLED:
                    throw new QueryFailed(sprintf('Athena query %s failed: %s', $id, $status->getStateChangeReason() ?? 'no reason'));
            }
            $this->clock->sleep(self::CHECK_EVERY_SECONDS);
        } while ($this->clock->now() < $deadline);

        return false;
    }

    /** @return list<string> */
    public function columns(string $id): array
    {
        $metadata = $this->athena->getQueryResults(['QueryExecutionId' => $id, 'MaxResults' => 1])->getResultSet()?->getResultSetMetadata();

        return array_map(static fn (ColumnInfo $column) => $column->getName(), array_values($metadata?->getColumnInfo() ?? []));
    }

    /** @return iterable<list<string|null>> The first row of a SELECT has the names of the columns. */
    public function rows(string $id): iterable
    {
        foreach ($this->athena->getQueryResults(['QueryExecutionId' => $id]) as $row) {
            yield array_map(static fn (Datum $cell) => $cell->getVarCharValue(), array_values($row->getData()));
        }
    }

    /** @return list<SavedQueryResponse> those from website/infra/lib/access-logs-queries.ts */
    public function savedQueries(): array
    {
        $queries = [];
        foreach ($this->athena->listNamedQueries(['WorkGroup' => $this->workGroup]) as $id) {
            $query = $this->athena->getNamedQuery(['NamedQueryId' => $id])->getNamedQuery();
            if ($query !== null) {
                $queries[] = new SavedQueryResponse($query->getName(), $query->getDescription() ?? '', $query->getQueryString());
            }
        }

        return $queries;
    }
}
