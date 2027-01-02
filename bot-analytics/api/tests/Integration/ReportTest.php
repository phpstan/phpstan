<?php declare(strict_types = 1);

namespace App\Tests\Integration;

use App\Report\AudienceResponse;
use App\Report\BotResponse;
use App\Report\CountResponse;
use App\Report\ReportController;
use App\Report\ReportQuery;
use App\Report\ReportResponse;
use App\Traffic\Audience;
use App\Traffic\Comparison;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversNothing]
final class ReportTest extends ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->signIn();
    }

    /** The boxes of the dashboard count the same requests in different ways. */
    public function testAllPartsOfTheReportAddUp(): void
    {
        $report = $this->report(new ReportQuery(
            new DateTimeImmutable('2026-12-27 UTC'),
            new DateTimeImmutable('2027-01-02 UTC'),
            Comparison::None,
            page: '/config-reference',
        ));
        $people = self::sum($report->audiences, Audience::People);
        $total = self::sum($report->audiences);

        self::assertGreaterThan($people, $total);
        self::assertSame($total, array_sum(array_merge(...array_map(static fn (AudienceResponse $row) => $row->series, $report->audiences))));
        self::assertSame($total, self::sum($report->countries));
        self::assertSame($people, self::sum($report->referrers));
        self::assertSame($total, self::sum($report->formats));
        self::assertSame($total - $people, self::sum($report->bots));
        self::assertEquals([new CountResponse('/config-reference', $total, null)], $report->pages);
    }

    public function testComparesAnUnfinishedDayWithTheSameHours(): void
    {
        $report = $this->report(new ReportQuery(new DateTimeImmutable('2027-01-02 UTC'), new DateTimeImmutable('2027-01-02 UTC')));

        self::assertEquals(new DateTimeImmutable('2027-01-02 11:00 UTC'), $report->period->end);
        self::assertEquals(new DateTimeImmutable('2027-01-01 11:00 UTC'), $report->comparedPeriod?->end);
        self::assertCount(11, $report->audiences[0]->series);
        self::assertCount(11, $report->audiences[0]->previousSeries ?? []);
    }

    public function testReadsTheQueryString(): void
    {
        $this->client->request('GET', '/api/report?from=2027-01-01&to=2027-01-02&compare=previous_year&bot=Claude-User&format=markdown&referrer=');
        $json = (string) $this->client->getResponse()->getContent();

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/json');
        self::assertStringContainsString('"period":{"start":"2027-01-01T00:00:00+00:00","end":"2027-01-02T11:00:00+00:00"', $json);
        self::assertStringContainsString('"comparedPeriod":{"start":"2026-01-01T00:00:00+00:00","end":"2026-01-02T11:00:00+00:00"', $json);
        self::assertMatchesRegularExpression('~"bots":\[\{"bot":"Claude-User",[^}]+\}\],~', $json);
        self::assertMatchesRegularExpression('~"formats":\[\{"value":"markdown",[^}]+\}\]~', $json);
    }

    /** An empty referrer is a filter too, unlike a missing one. */
    public function testFiltersByAnEmptyReferrer(): void
    {
        $this->client->request('GET', '/api/report?from=2026-12-27&to=2026-12-28&referrer=');
        $direct = (string) $this->client->getResponse()->getContent();
        $this->client->request('GET', '/api/report?from=2026-12-27&to=2026-12-28');
        $all = (string) $this->client->getResponse()->getContent();

        self::assertMatchesRegularExpression('~"referrers":\[\{"value":"",[^}]+\}\],~', $direct);
        self::assertStringContainsString('{"value":"github.com",', $all);
    }

    #[DataProvider('invalidQueries')]
    public function testRejectsAnInvalidQuery(string $query): void
    {
        $this->client->request('GET', '/api/report?' . $query);

        self::assertResponseStatusCodeSame(422);
        self::assertResponseHeaderSame('Content-Type', 'application/problem+json');
    }

    /** @return iterable<string, array{string}> */
    public static function invalidQueries(): iterable
    {
        yield 'no period' => [''];
        yield 'reversed period' => ['from=2026-12-02&to=2026-12-01'];
        yield 'not a date' => ['from=yesterday&to=2026-12-01'];
        yield 'unknown bot' => ['from=2026-12-01&to=2026-12-01&bot=Nobody'];
    }

    private function report(ReportQuery $query): ReportResponse
    {
        return self::getContainer()->get(ReportController::class)($query);
    }

    /** @param list<AudienceResponse|BotResponse|CountResponse> $rows */
    private static function sum(array $rows, ?Audience $audience = null): int
    {
        $sum = 0;
        foreach ($rows as $row) {
            if ($audience === null || ($row instanceof AudienceResponse && $row->audience === $audience)) {
                $sum += $row->requests;
            }
        }

        return $sum;
    }
}
