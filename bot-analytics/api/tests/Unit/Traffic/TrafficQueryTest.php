<?php declare(strict_types = 1);

namespace App\Tests\Unit\Traffic;

use App\Traffic\Audience;
use App\Traffic\Bot;
use App\Traffic\Interval;
use App\Traffic\Period;
use App\Traffic\RequestedFormat;
use App\Traffic\TrafficFilter;
use App\Traffic\TrafficQuery;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(TrafficQuery::class)]
#[UsesClass(Interval::class)]
#[UsesClass(Period::class)]
#[UsesClass(TrafficFilter::class)]
final class TrafficQueryTest extends TestCase
{
    public function testCountsThePeriodByDays(): void
    {
        $period = Period::ofDays(new DateTimeImmutable('2026-12-30 UTC'), new DateTimeImmutable('2027-01-02 UTC'), new DateTimeImmutable('2027-01-02 11:42 UTC'));

        self::assertSame(<<<'SQL'
            WITH counted AS (
                SELECT dimension, value, position, sum(requests) AS requests
                FROM phpstan_org.page_requests
                CROSS JOIN UNNEST(
                    ARRAY['series', 'bots', IF(not_found, 'missing_pages', 'pages'), 'referrers', 'countries', 'formats'],
                    ARRAY[
                        audience,
                        NULLIF(bot, ''),
                        page,
                        -- links between our own websites, and domains that redirect here, are not where people come from
                        IF(audience = 'people' AND NOT regexp_like(referrer, '(^|\.)phpstan\.(org|com|dev)$'), referrer),
                        country,
                        format
                    ],
                    ARRAY[date_diff('hour', TIMESTAMP '2026-12-30 00:00:00', hour) / 24, 0, 0, 0, 0, 0]
                ) AS dimensions (dimension, value, position)
                WHERE value IS NOT NULL AND hour >= TIMESTAMP '2026-12-30 00:00:00' AND hour < TIMESTAMP '2027-01-02 11:00:00'
                GROUP BY dimension, value, position
            ), ranked AS (
                SELECT *, row_number() OVER (PARTITION BY dimension ORDER BY requests DESC, value) AS rank
                FROM counted
            )
            SELECT dimension, value, position, requests
            FROM ranked
            WHERE dimension = 'series' OR rank <= 1000
            SQL, TrafficQuery::sql($period, new TrafficFilter()));
    }

    public function testFiltersByEverything(): void
    {
        self::assertStringContainsString(
            " AND audience = 'ai_agents' AND bot = 'Claude-User' AND page = '/try' AND referrer = '' AND country = 'CZ' AND format = 'markdown'\n",
            self::sql(new TrafficFilter(Audience::AiAgents, Bot::ClaudeUser, '/try', '', 'CZ', RequestedFormat::Markdown)),
        );
    }

    public function testAValueCannotEndItsQuotes(): void
    {
        self::assertStringContainsString(" AND page = '/''; DROP TABLE x --\\''{start}'\n", self::sql(new TrafficFilter(page: "/'; DROP TABLE x --\\'{start}")));
    }

    private static function sql(TrafficFilter $filter): string
    {
        $day = new DateTimeImmutable('2026-12-01 UTC');

        return TrafficQuery::sql(Period::ofDays($day, $day, new DateTimeImmutable('2027-01-02 UTC')), $filter);
    }
}
