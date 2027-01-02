<?php declare(strict_types = 1);

namespace App\Tests\Unit\Report;

use App\Report\ReportQuery;
use App\Traffic\Audience;
use App\Traffic\Bot;
use App\Traffic\Comparison;
use App\Traffic\RequestedFormat;
use App\Traffic\TrafficFilter;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;

#[CoversClass(ReportQuery::class)]
#[UsesClass(TrafficFilter::class)]
final class ReportQueryTest extends TestCase
{
    /** @param array<string, string> $expected */
    #[DataProvider('periods')]
    public function testValidation(string $from, string $to, array $expected): void
    {
        $violations = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator()
            ->validate(new ReportQuery(new DateTimeImmutable($from), new DateTimeImmutable($to)));

        $messages = [];
        foreach ($violations as $violation) {
            $messages[$violation->getPropertyPath()] = (string) $violation->getMessage();
        }

        self::assertSame($expected, $messages);
    }

    /** @return iterable<string, array{string, string, array<string, string>}> */
    public static function periods(): iterable
    {
        yield 'one day' => ['2026-12-01', '2026-12-01', []];
        yield 'reversed' => ['2026-12-02', '2026-12-01', ['from' => 'The first day must not be after the last one.']];
        yield 'two years with a leap day' => ['2024-01-01', '2025-12-31', []];
        yield 'too long' => ['2024-01-01', '2026-01-01', ['from' => 'The period can have at most 731 days.']];
    }

    public function testFilter(): void
    {
        $day = new DateTimeImmutable('2026-12-01');

        self::assertEquals(
            new TrafficFilter(Audience::AiAgents, Bot::ClaudeUser, '/a', 'github.com', 'CZ', RequestedFormat::Markdown),
            new ReportQuery($day, $day, Comparison::None, Audience::AiAgents, Bot::ClaudeUser, '/a', 'github.com', 'CZ', RequestedFormat::Markdown)->filter(),
        );
        self::assertEquals(new TrafficFilter(), new ReportQuery($day, $day)->filter());
    }
}
