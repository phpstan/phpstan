<?php declare(strict_types = 1);

namespace App\Traffic;

/** Requests for pages. Assets, redirects and our own tools are left out. */
interface TrafficRepository
{
    /** @return list<TrafficCounts> one for each period, which are counted at the same time */
    public function count(TrafficFilter $filter, Period ...$periods): array;
}
