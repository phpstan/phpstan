<?php declare(strict_types = 1);

namespace App\Traffic;

use App\Athena\AthenaRepository;
use RuntimeException;

final readonly class AthenaTrafficRepository implements TrafficRepository
{
    /** API Gateway gives up after 30 seconds. */
    private const int MAX_SECONDS = 24;

    public function __construct(private AthenaRepository $athena)
    {
    }

    public function count(TrafficFilter $filter, Period ...$periods): array
    {
        $queries = [];
        foreach ($periods as $period) {
            $queries[] = [$period, $this->athena->start(TrafficQuery::sql($period, $filter))];
        }

        $counts = [];
        foreach ($queries as [$period, $id]) {
            if (!$this->athena->wait($id, self::MAX_SECONDS)) {
                throw new RuntimeException(sprintf('Athena query %s takes too long.', $id));
            }
            $counts[] = TrafficCounter::count($period, $this->rows($id));
        }

        return $counts;
    }

    /** @return iterable<TrafficRow> */
    private function rows(string $id): iterable
    {
        foreach ($this->athena->rows($id) as $row) {
            // the first one has the names of the columns
            if ($row[0] !== 'dimension') {
                [$dimension, $value, $position, $requests] = array_map(strval(...), $row);

                yield new TrafficRow(Dimension::from($dimension), $value, (int) $position, (int) $requests);
            }
        }
    }
}
