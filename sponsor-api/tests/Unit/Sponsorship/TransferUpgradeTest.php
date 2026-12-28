<?php declare(strict_types = 1);

namespace App\Tests\Unit\Sponsorship;

use App\Sponsorship\Frequency;
use App\Sponsorship\Period;
use App\Sponsorship\Plan;
use App\Sponsorship\SponsorshipId;
use App\Sponsorship\Tier;
use App\Sponsorship\TransferUpgrade;
use App\Sponsorship\UpgradePrice;
use App\Tests\TestPlan;
use App\Vat\VatTreatment;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\Attributes\UsesNamespace;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

#[CoversClass(TransferUpgrade::class)]
#[CoversClass(UpgradePrice::class)]
#[UsesNamespace('App')]
final class TransferUpgradeTest extends TestCase
{
    // 265 of 365 days are left: 3600 × 265 / 365 = 2613.70 and 1200 × 265 / 365 = 871.23
    #[TestWith(['2027-04-11T15:00:00Z', 1742_47, 871_23, '2027-04-11'], 'in the middle of the year')]
    #[TestWith(['2027-01-01T08:00:00Z', 2400_00, 1200_00, '2027-01-01'], 'on the first day')]
    // it is already 1 January in Prague
    #[TestWith(['2026-12-31T23:30:00Z', 2400_00, 1200_00, '2027-01-01'], 'just before the start')]
    // 3600 / 365 = 9.86 and 1200 / 365 = 3.29
    #[TestWith(['2027-12-31T00:00:00Z', 6_57, 3_29, '2027-12-31'], 'on the last day but one')]
    public function testPrice(string $now, int $net, int $unused, string $start): void
    {
        $upgrade = self::upgrade($now, '2028-01-01T00:00:00Z');

        self::assertSame([$net, $unused], [$upgrade->netAmount, $upgrade->unused]);
        self::assertEquals(new Period(new DateTimeImmutable($start . 'T00:00:00Z'), new DateTimeImmutable('2028-01-01T00:00:00Z')), $upgrade->period);
    }

    public function testMonthly(): void
    {
        // 16 of 31 days are left: 50 × 16 / 31 = 25.81 and 30 × 16 / 31 = 15.48
        $upgrade = TransferUpgrade::of(
            new Plan(Tier::SmallTeam, Frequency::Monthly, 30_00),
            new Plan(Tier::SmallTeam, Frequency::Monthly, 50_00),
            new DateTimeImmutable('2027-01-16T00:00:00Z'),
            new DateTimeImmutable('2027-02-01T00:00:00Z'),
        );

        self::assertSame([10_33, 15_48], [$upgrade->netAmount, $upgrade->unused]);
    }

    public function testVatIsAdded(): void
    {
        $price = self::upgrade('2027-01-01T00:00:00Z', '2028-01-01T00:00:00Z')->price(VatTreatment::Czech);

        self::assertSame([2400_00, 504_00, 2904_00, 1200_00], [$price->price->net, $price->price->vat, $price->price->total, $price->unused]);
        self::assertEquals(new DateTimeImmutable('2028-01-01T00:00:00Z'), $price->paidUntil);
    }

    public function testReference(): void
    {
        self::assertSame(
            '01941f29-7c00-7000-8000-000000000001-silver-company-360000-2028-01-01',
            self::upgrade('2027-04-11T15:00:00Z', '2028-01-01T00:00:00Z')->reference(SponsorshipId::fromString('01941f29-7c00-7000-8000-000000000001')),
        );
    }

    public function testEndIsReadFromTheReference(): void
    {
        self::assertEquals(new DateTimeImmutable('2028-01-01T00:00:00Z'), TransferUpgrade::endIn('01941f29-7c00-7000-8000-000000000001-silver-company-2028-01-01'));
    }

    #[TestWith(['01941f29-7c00-7000-8000-000000000001'])]
    #[TestWith(["x-2028-01-01\n"])]
    #[TestWith(['x-2028-01-01-x'])]
    public function testOtherReferences(string $reference): void
    {
        $this->expectException(UnexpectedValueException::class);

        TransferUpgrade::endIn($reference);
    }

    private static function upgrade(string $now, string $paidUntil): TransferUpgrade
    {
        return TransferUpgrade::of(
            TestPlan::of(Tier::BronzeCompany, Frequency::Annual),
            TestPlan::of(Tier::SilverCompany, Frequency::Annual),
            new DateTimeImmutable($now),
            new DateTimeImmutable($paidUntil),
        );
    }
}
