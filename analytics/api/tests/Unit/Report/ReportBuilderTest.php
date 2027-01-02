<?php declare(strict_types = 1);

namespace App\Tests\Unit\Report;

use App\Report\AudienceResponse;
use App\Report\BotResponse;
use App\Report\CountResponse;
use App\Report\ReportBuilder;
use App\Traffic\Audience;
use App\Traffic\Bot;
use App\Traffic\Comparison;
use App\Traffic\Interval;
use App\Traffic\Period;
use App\Traffic\TrafficCounts;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReportBuilder::class)]
#[UsesClass(Bot::class)]
#[UsesClass(Interval::class)]
#[UsesClass(Period::class)]
#[UsesClass(TrafficCounts::class)]
final class ReportBuilderTest extends TestCase
{
    private Period $period;

    protected function setUp(): void
    {
        $this->period = Period::ofDays(
            new DateTimeImmutable('2026-12-10 UTC'),
            new DateTimeImmutable('2026-12-12 UTC'),
            new DateTimeImmutable('2027-01-02 UTC'),
        );
    }

    public function testComparesAudiences(): void
    {
        $compared = $this->period->comparedTo(Comparison::PreviousPeriod);
        $report = new ReportBuilder()->build(
            $this->period,
            new TrafficCounts(series: ['people' => [10, 20, 30], 'ai_agents' => [1, 2, 4]]),
            $compared,
            new TrafficCounts(series: ['people' => [5, 5, 6], 'scripts' => [0, 7, 0]]),
        );

        self::assertEquals([
            new AudienceResponse(Audience::People, 60, 16, [10, 20, 30], [5, 5, 6]),
            new AudienceResponse(Audience::AiAgents, 7, 0, [1, 2, 4], [0, 0, 0]),
            new AudienceResponse(Audience::AiSearch, 0, 0, [0, 0, 0], [0, 0, 0]),
            new AudienceResponse(Audience::AiTraining, 0, 0, [0, 0, 0], [0, 0, 0]),
            new AudienceResponse(Audience::OtherBots, 0, 0, [0, 0, 0], [0, 0, 0]),
            new AudienceResponse(Audience::Scripts, 0, 7, [0, 0, 0], [0, 7, 0]),
        ], $report->audiences);
        self::assertSame(Interval::Day, $report->interval);
        self::assertEquals($this->period->start, $report->period->start);
        self::assertEquals($this->period->end, $report->period->end);
        self::assertEquals($this->period->intervalStarts(), $report->period->intervalStarts);
        self::assertEquals($compared?->start, $report->comparedPeriod?->start);
    }

    public function testSortsRowsAndKeepsThoseThatAreNew(): void
    {
        $report = new ReportBuilder()->build(
            $this->period,
            new TrafficCounts(
                bots: ['GPTBot' => 3, 'Claude-User' => 8],
                pages: ['/a' => 1, '/b' => 3, '/c' => 2],
                missingPages: ['/old' => 4],
                referrers: ['' => 5],
                countries: ['CZ' => 6],
                formats: ['html' => 7],
            ),
            $this->period->comparedTo(Comparison::PreviousPeriod),
            new TrafficCounts(
                bots: ['GPTBot' => 2],
                pages: ['/gone' => 9, '/c' => 4, '/a' => 1],
                missingPages: ['/old' => 1],
                referrers: ['' => 2],
                countries: ['CZ' => 3],
                formats: ['html' => 5],
            ),
        );

        self::assertEquals([
            new BotResponse(Bot::ClaudeUser, 'Claude-User', 'Anthropic', Audience::AiAgents, 8, 0),
            new BotResponse(Bot::Gpt, 'GPTBot', 'OpenAI', Audience::AiTraining, 3, 2),
        ], $report->bots);
        self::assertEquals([new CountResponse('/b', 3, 0), new CountResponse('/c', 2, 4), new CountResponse('/a', 1, 1)], $report->pages);
        self::assertEquals([new CountResponse('/old', 4, 1)], $report->missingPages);
        self::assertEquals([new CountResponse('', 5, 2)], $report->referrers);
        self::assertEquals([new CountResponse('CZ', 6, 3)], $report->countries);
        self::assertEquals([new CountResponse('html', 7, 5)], $report->formats);
    }

    public function testHasNothingPreviousWithoutComparison(): void
    {
        $report = new ReportBuilder()->build($this->period, new TrafficCounts(pages: ['/a' => 1]), null, null);

        self::assertNull($report->comparedPeriod);
        self::assertEquals(new AudienceResponse(Audience::People, 0, null, [0, 0, 0], null), $report->audiences[0]);
        self::assertEquals([new CountResponse('/a', 1, null)], $report->pages);
    }

    public function testKeepsOnlyTheMostRequestedRows(): void
    {
        $pages = [];
        for ($i = 1; $i <= 101; $i++) {
            $pages['/' . $i] = $i;
        }

        $report = new ReportBuilder()->build($this->period, new TrafficCounts(pages: $pages), null, null);

        self::assertCount(100, $report->pages);
        self::assertSame('/101', $report->pages[0]->value);
        self::assertSame('/2', $report->pages[99]->value);
    }
}
