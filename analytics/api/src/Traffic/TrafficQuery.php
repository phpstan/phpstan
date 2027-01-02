<?php declare(strict_types = 1);

namespace App\Traffic;

/**
 * Counts the requests of a period by every Dimension, while reading the table once.
 * website/infra creates the table and updates it every hour.
 */
final readonly class TrafficQuery
{
    /** More than the report shows, so that what has fallen out of it still has its previous number. */
    private const int MAX_VALUES = 1000;

    public static function sql(Period $period, TrafficFilter $filter): string
    {
        $start = $period->start->format('Y-m-d H:i:s');
        $conditions = [
            sprintf("hour >= TIMESTAMP '%s'", $start),
            sprintf("hour < TIMESTAMP '%s'", $period->end->format('Y-m-d H:i:s')),
        ];
        foreach ([
            'audience' => $filter->audience?->value,
            'bot' => $filter->bot?->value,
            'page' => $filter->page,
            'referrer' => $filter->referrer,
            'country' => $filter->country,
            'format' => $filter->format?->value,
        ] as $column => $value) {
            if ($value !== null) {
                $conditions[] = sprintf('%s = %s', $column, self::literal($value));
            }
        }

        return strtr(
            <<<'SQL'
                WITH counted AS (
                    SELECT dimension, value, position, sum(requests) AS requests
                    FROM phpstan_org.page_requests
                    CROSS JOIN UNNEST(ARRAY[
                        ROW('series', audience, date_diff('hour', TIMESTAMP '{start}', hour) / {hours}),
                        ROW('bots', NULLIF(bot, ''), 0),
                        ROW(IF(not_found, 'missing_pages', 'pages'), page, 0),
                        -- links between our own websites, and domains that redirect here, are not where people come from
                        ROW('referrers', IF(audience = 'people' AND NOT regexp_like(referrer, '(^|\.)phpstan\.(org|com|dev)$'), referrer), 0),
                        ROW('countries', country, 0),
                        ROW('formats', format, 0)
                    ]) AS dimensions (dimension, value, position)
                    WHERE value IS NOT NULL AND {conditions}
                    GROUP BY dimension, value, position
                ), ranked AS (
                    SELECT *, row_number() OVER (PARTITION BY dimension ORDER BY requests DESC, value) AS rank
                    FROM counted
                )
                SELECT dimension, value, position, requests
                FROM ranked
                WHERE dimension = 'series' OR rank <= {max_values}
                SQL,
            [
                '{start}' => $start,
                '{hours}' => $period->interval()->hours(),
                '{max_values}' => self::MAX_VALUES,
                '{conditions}' => implode(' AND ', $conditions),
            ],
        );
    }

    /** A quote is the only character that Athena treats specially inside of quotes. */
    private static function literal(string $value): string
    {
        return "'" . str_replace("'", "''", $value) . "'";
    }
}
