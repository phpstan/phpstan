<?php declare(strict_types = 1);

namespace App\Tests\Unit\Sponsorship;

use App\Sponsorship\Frequency;
use App\Sponsorship\Plan;
use App\Sponsorship\Tier;
use App\Tests\TestPlan;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Plan::class)]
#[CoversClass(Tier::class)]
#[CoversClass(Frequency::class)]
final class PlanTest extends TestCase
{
    /** @param int $price euro cents */
    #[DataProvider('prices')]
    public function testIsOffered(Tier $tier, Frequency $frequency, int $price, bool $expected): void
    {
        self::assertSame($expected, new Plan($tier, $frequency, $price)->isOffered());
    }

    /** @return iterable<string, array{Tier, Frequency, int, bool}> */
    public static function prices(): iterable
    {
        // the last amounts of each tier are followed by the first one of the next tier
        $ranges = [
            [Tier::IndividualDeveloper, Frequency::Monthly, 5, 29],
            [Tier::SmallTeam, Frequency::Monthly, 30, 99],
            [Tier::BronzeCompany, Frequency::Monthly, 100, 299],
            [Tier::SilverCompany, Frequency::Monthly, 300, 499],
            [Tier::GoldCompany, Frequency::Monthly, 500, 100_000],
            [Tier::IndividualDeveloper, Frequency::Annual, 60, 359],
            [Tier::BronzeCompany, Frequency::Annual, 1200, 3599],
            [Tier::GoldCompany, Frequency::Annual, 6000, 100_000],
        ];
        foreach ($ranges as [$tier, $frequency, $lowest, $highest]) {
            $name = $tier->value . ' ' . $frequency->value;
            yield "$name: too little" => [$tier, $frequency, ($lowest - 1) * 100, false];
            yield "$name: lowest" => [$tier, $frequency, $lowest * 100, true];
            yield "$name: highest" => [$tier, $frequency, $highest * 100, true];
            yield "$name: too much" => [$tier, $frequency, ($highest + 1) * 100, false];
        }

        yield 'cents' => [Tier::BronzeCompany, Frequency::Monthly, 100_01, false];
        yield 'fifty cents' => [Tier::BronzeCompany, Frequency::Monthly, 150_50, false];
    }

    public function testAsOffered(): void
    {
        $custom = new Plan(Tier::BronzeCompany, Frequency::Annual, 1500_00);

        self::assertEquals($custom, $custom->asOffered());
        self::assertEquals(new Plan(Tier::BronzeCompany, Frequency::Annual, 1200_00), new Plan(Tier::BronzeCompany, Frequency::Annual, 900_00)->asOffered());
    }

    public function testPrices(): void
    {
        self::assertSame([5_00, 30_00, 100_00, 300_00, 500_00], array_map(static fn (Tier $tier) => $tier->monthlyPrice(), Tier::cases()));
    }

    public function testEquals(): void
    {
        $plan = new Plan(Tier::BronzeCompany, Frequency::Monthly, 100_00);

        self::assertTrue($plan->equals(new Plan(Tier::BronzeCompany, Frequency::Monthly, 100_00)));
        self::assertFalse($plan->equals(new Plan(Tier::BronzeCompany, Frequency::Monthly, 101_00)));
        self::assertFalse(new Plan(Tier::GoldCompany, Frequency::Monthly, 6000_00)->equals(new Plan(Tier::GoldCompany, Frequency::Annual, 6000_00)));
    }

    #[DataProvider('changes')]
    public function testIsUpgrade(Plan $from, Plan $to, bool $expected): void
    {
        self::assertSame($expected, $from->isUpgradeTo($to));
    }

    /** @return iterable<string, array{Plan, Plan, bool}> */
    public static function changes(): iterable
    {
        $bronzeMonthly = TestPlan::of(Tier::BronzeCompany, Frequency::Monthly);
        $bronzeAnnual = TestPlan::of(Tier::BronzeCompany, Frequency::Annual);
        $goldMonthly = TestPlan::of(Tier::GoldCompany, Frequency::Monthly);
        $goldAnnual = TestPlan::of(Tier::GoldCompany, Frequency::Annual);

        yield 'same plan' => [$bronzeMonthly, $bronzeMonthly, false];
        yield 'higher tier' => [$bronzeMonthly, $goldMonthly, true];
        yield 'monthly to annual' => [$bronzeMonthly, $bronzeAnnual, true];
        yield 'higher tier and annual' => [$bronzeMonthly, $goldAnnual, true];
        yield 'lower tier' => [$goldAnnual, $bronzeAnnual, false];
        yield 'annual to monthly' => [$bronzeAnnual, $bronzeMonthly, false];
        yield 'higher tier, but monthly' => [$bronzeAnnual, $goldMonthly, false];
        yield 'higher amount' => [$bronzeMonthly, new Plan(Tier::BronzeCompany, Frequency::Monthly, 101_00), true];
        yield 'higher annual amount' => [$bronzeAnnual, new Plan(Tier::BronzeCompany, Frequency::Annual, 1201_00), true];
        yield 'lower amount' => [new Plan(Tier::BronzeCompany, Frequency::Monthly, 101_00), $bronzeMonthly, false];
        yield 'annual, as much a month' => [new Plan(Tier::BronzeCompany, Frequency::Monthly, 150_00), new Plan(Tier::BronzeCompany, Frequency::Annual, 1800_00), true];
        yield 'annual, but less a month' => [new Plan(Tier::BronzeCompany, Frequency::Monthly, 150_00), new Plan(Tier::BronzeCompany, Frequency::Annual, 1799_00), false];
        yield 'annual, but a lower tier' => [$goldMonthly, $bronzeAnnual, false];
    }
}
