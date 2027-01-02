<?php declare(strict_types = 1);

namespace App\Mcp;

/** Without columns and rows while the query is still running. */
final readonly class QueryResponse
{
    /**
     * @param list<string> $columns
     * @param list<list<string|null>> $rows
     * @param bool $hasMoreRows than the limit allows
     */
    public function __construct(
        public string $id,
        public bool $isFinished,
        public array $columns = [],
        public array $rows = [],
        public bool $hasMoreRows = false,
    ) {
    }
}
