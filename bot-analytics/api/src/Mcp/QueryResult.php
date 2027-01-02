<?php declare(strict_types = 1);

namespace App\Mcp;

/** What an agent gets of the rows that Athena has returned. */
final readonly class QueryResult
{
    public const string IP_ADDRESS = '[IP address]';

    /**
     * @param list<string> $columns
     * @param iterable<list<string|null>> $rows
     */
    public static function of(string $id, array $columns, iterable $rows, int $limit): QueryResponse
    {
        $shown = [];
        $isFirst = true;
        foreach ($rows as $row) {
            // only a SELECT has its columns in the first row, unlike SHOW or DESCRIBE
            $isHeader = $isFirst && $row === $columns;
            $isFirst = false;
            if ($isHeader) {
                continue;
            }
            if (count($shown) === $limit) {
                return new QueryResponse($id, true, $columns, $shown, true);
            }
            $shown[] = array_map(self::withoutIpAddresses(...), $row);
        }

        return new QueryResponse($id, true, $columns, $shown);
    }

    /**
     * IP addresses are personal data, which should not end up in a thread by accident. They can still be counted
     * and grouped by. Looks at whole words, because versions such as Chrome/120.0.0.0 look the same.
     */
    private static function withoutIpAddresses(?string $value): ?string
    {
        return $value === null ? null : preg_replace_callback(
            '~[^\s,;=()\[\]{}"]+~',
            static fn (array $word) => filter_var($word[0], FILTER_VALIDATE_IP) === false ? $word[0] : self::IP_ADDRESS,
            $value,
        );
    }
}
