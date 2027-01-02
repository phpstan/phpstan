<?php declare(strict_types = 1);

namespace App\Tests\Unit\Mcp;

use App\Mcp\QueryResponse;
use App\Mcp\QueryResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(QueryResult::class)]
final class QueryResultTest extends TestCase
{
    /** @param list<list<string|null>> $rows */
    #[DataProvider('results')]
    public function testShowsRows(array $rows, int $limit, QueryResponse $expected): void
    {
        self::assertEquals($expected, QueryResult::of('id', ['bot', 'requests'], $rows, $limit));
    }

    /** @return iterable<string, array{list<list<string|null>>, int, QueryResponse}> */
    public static function results(): iterable
    {
        $columns = ['bot', 'requests'];

        yield 'nothing' => [[$columns], 2, new QueryResponse('id', true, $columns)];
        yield 'as many as the limit' => [[$columns, ['GPTBot', '1'], [null, '2']], 2, new QueryResponse('id', true, $columns, [['GPTBot', '1'], [null, '2']])];
        yield 'more than the limit' => [[$columns, ['GPTBot', '1'], [null, '2'], ['CCBot', '3']], 2, new QueryResponse('id', true, $columns, [['GPTBot', '1'], [null, '2']], true)];
        yield 'without a header' => [[['GPTBot', '1']], 2, new QueryResponse('id', true, $columns, [['GPTBot', '1']])];
        yield 'values that equal the header' => [[$columns, $columns], 2, new QueryResponse('id', true, $columns, [$columns])];
    }

    #[DataProvider('values')]
    public function testReplacesIpAddresses(string $value, string $expected): void
    {
        self::assertSame([[$expected]], QueryResult::of('id', ['value'], [[$value]], 1)->rows);
    }

    /** @return iterable<string, array{string, string}> */
    public static function values(): iterable
    {
        yield 'IPv4' => ['192.0.2.1', '[IP address]'];
        yield 'IPv6' => ['2001:db8::1', '[IP address]'];
        yield 'array' => ['[192.0.2.1, 2001:db8::1]', '[[IP address], [IP address]]'];
        yield 'map' => ['{192.0.2.1=5, a=192.0.2.2}', '{[IP address]=5, a=[IP address]}'];
        yield 'JSON' => ['{"ip":"192.0.2.1"}', '{"ip":"[IP address]"}'];
        yield 'version' => ['Mozilla/5.0 (X11; Linux) Chrome/120.0.0.0', 'Mozilla/5.0 (X11; Linux) Chrome/120.0.0.0'];
        yield 'time' => ['2027-01-02 15:00:00', '2027-01-02 15:00:00'];
    }
}
