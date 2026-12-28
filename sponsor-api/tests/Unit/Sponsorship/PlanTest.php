<?php declare(strict_types = 1);

namespace App\Tests\Unit\Sponsorship;

use App\Sponsorship\Frequency;
use App\Sponsorship\Plan;
use App\Sponsorship\Tier;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Plan::class)]
#[CoversClass(Tier::class)]
#[CoversClass(Frequency::class)]
final class PlanTest extends TestCase
{
    #[DataProvider('prices')]
    public function testPrice(Tier $tier, int $monthly, int $annual): void
    {
        self::assertSame($monthly, new Plan($tier, Frequency::Monthly)->price());
        self::assertSame($annual, new Plan($tier, Frequency::Annual)->price());
    }

    /** @return iterable<array{Tier, int, int}> */
    public static function prices(): iterable
    {
        yield [Tier::IndividualDeveloper, 500, 6000];
        yield [Tier::SmallTeam, 3000, 36000];
        yield [Tier::BronzeCompany, 10000, 120000];
        yield [Tier::SilverCompany, 30000, 360000];
        yield [Tier::GoldCompany, 50000, 600000];
    }

    #[DataProvider('changes')]
    public function testIsUpgrade(Plan $from, Plan $to, bool $expected): void
    {
        self::assertSame($expected, $from->isUpgradeTo($to));
    }

    /** @return iterable<string, array{Plan, Plan, bool}> */
    public static function changes(): iterable
    {
        $bronzeMonthly = new Plan(Tier::BronzeCompany, Frequency::Monthly);
        $bronzeAnnual = new Plan(Tier::BronzeCompany, Frequency::Annual);
        $goldMonthly = new Plan(Tier::GoldCompany, Frequency::Monthly);
        $goldAnnual = new Plan(Tier::GoldCompany, Frequency::Annual);

        yield 'same plan' => [$bronzeMonthly, $bronzeMonthly, false];
        yield 'higher tier' => [$bronzeMonthly, $goldMonthly, true];
        yield 'monthly to annual' => [$bronzeMonthly, $bronzeAnnual, true];
        yield 'higher tier and annual' => [$bronzeMonthly, $goldAnnual, true];
        yield 'lower tier' => [$goldAnnual, $bronzeAnnual, false];
        yield 'annual to monthly' => [$bronzeAnnual, $bronzeMonthly, false];
        yield 'higher tier, but monthly' => [$bronzeAnnual, $goldMonthly, false];
        yield 'annual, but a lower tier' => [$goldMonthly, $bronzeAnnual, false];
    }
}
