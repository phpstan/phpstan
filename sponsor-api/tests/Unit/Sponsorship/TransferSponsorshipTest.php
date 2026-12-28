<?php declare(strict_types = 1);

namespace App\Tests\Unit\Sponsorship;

use App\Sponsor\SponsorId;
use App\Sponsorship\Collection;
use App\Sponsorship\EndReason;
use App\Sponsorship\Event\FakturoidGeneratorLinked;
use App\Sponsorship\Event\OneTimeSponsorshipStarted;
use App\Sponsorship\Event\OverdueResolved;
use App\Sponsorship\Event\SponsorshipActivated;
use App\Sponsorship\Event\SponsorshipCancelled;
use App\Sponsorship\Event\SponsorshipChanged;
use App\Sponsorship\Event\SponsorshipChangeScheduled;
use App\Sponsorship\Event\SponsorshipEnded;
use App\Sponsorship\Event\SponsorshipFellOverdue;
use App\Sponsorship\Event\SponsorshipRenewed;
use App\Sponsorship\Event\SponsorshipResumed;
use App\Sponsorship\Event\SponsorshipStarted;
use App\Sponsorship\Event\UpgradeInvoiced;
use App\Sponsorship\Frequency;
use App\Sponsorship\Initiator;
use App\Sponsorship\Period;
use App\Sponsorship\Plan;
use App\Sponsorship\Sponsorship;
use App\Sponsorship\SponsorshipId;
use App\Sponsorship\SponsorshipRefused;
use App\Sponsorship\Tier;
use App\Tests\TestPlan;
use DateTimeImmutable;
use Patchlevel\EventSourcing\Aggregate\AggregateRoot;
use Patchlevel\EventSourcing\PhpUnit\Test\AggregateRootTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesNamespace;

/** What is different when the money comes by bank transfer. */
#[CoversClass(Sponsorship::class)]
#[CoversClass(FakturoidGeneratorLinked::class)]
#[CoversClass(UpgradeInvoiced::class)]
#[UsesNamespace('App')]
final class TransferSponsorshipTest extends AggregateRootTestCase
{
    private const string ID = '01941f29-7c00-7000-8000-000000000001';
    private const string SILVER_2027 = self::ID . '-silver-company-360000-2028-01-01';
    private const string GOLD_2027 = self::ID . '-gold-company-600000-2028-01-01';

    /** @return class-string<AggregateRoot> */
    protected function aggregateClass(): string
    {
        return Sponsorship::class;
    }

    public function testRunsFromTheDayInPrague(): void
    {
        $this
            ->when(static fn () => Sponsorship::startByTransfer(self::id(), self::sponsorId(), self::plan(Tier::BronzeCompany), 'DE', new DateTimeImmutable('2026-12-31T23:30:00Z')))
            ->then(self::started(), new SponsorshipActivated(self::year(2027)));
    }

    public function testRefusesToStartOutsideSepa(): void
    {
        $this
            ->when(static fn () => Sponsorship::startByTransfer(self::id(), self::sponsorId(), self::plan(Tier::BronzeCompany), 'US', new DateTimeImmutable('2027-01-01T00:00:00Z')))
            ->expectsException(SponsorshipRefused::class);
    }

    public function testAmountHasToBelongToTheTier(): void
    {
        $this
            ->when(static fn () => Sponsorship::startByTransfer(self::id(), self::sponsorId(), new Plan(Tier::BronzeCompany, Frequency::Annual, 1199_00), 'DE', new DateTimeImmutable('2027-01-01T00:00:00Z')))
            ->expectsException(SponsorshipRefused::class);
    }

    public function testKnowsWhoCollects(): void
    {
        $this
            ->given(...self::active())
            ->when(static function (Sponsorship $sponsorship): void {
                self::assertTrue($sponsorship->isPaidByTransfer());
                self::assertSame(7, $sponsorship->fakturoidGeneratorId());
                $sponsorship->linkFakturoidGenerator(8);
            })
            ->then();
    }

    public function testOneTimeSponsorshipIsNotPaidByTransfer(): void
    {
        $this
            ->given(new OneTimeSponsorshipStarted(self::id(), self::sponsorId(), 50_00))
            ->when(static function (Sponsorship $sponsorship): void {
                self::assertFalse($sponsorship->isPaidByTransfer());
            })
            ->then();
    }

    public function testLinksItsGenerator(): void
    {
        $this
            ->given(self::started(), new SponsorshipActivated(self::year(2027)))
            ->when(static function (Sponsorship $sponsorship): void {
                self::assertNull($sponsorship->fakturoidGeneratorId());
                $sponsorship->linkFakturoidGenerator(7);
            })
            ->then(new FakturoidGeneratorLinked(7));
    }

    public function testNextInvoiceRenewsIt(): void
    {
        $this
            ->given(...self::active())
            ->when(static function (Sponsorship $sponsorship): void {
                self::assertFalse($sponsorship->isRenewedBy(self::year(2027)));
                self::assertTrue($sponsorship->isRenewedBy(self::year(2028)));
                $sponsorship->periodPaid(self::year(2027));
                $sponsorship->periodPaid(self::year(2028));
                $sponsorship->periodPaid(self::year(2028));
            })
            ->then(new SponsorshipRenewed(self::year(2028)));
    }

    public function testFallsOverdueOnceAndRecovers(): void
    {
        $this
            ->given(...self::active())
            ->when(static function (Sponsorship $sponsorship): void {
                $sponsorship->transfersChecked(false);
                $sponsorship->transfersChecked(true);
                $sponsorship->transfersChecked(true);
                $sponsorship->transfersChecked(true);
                $sponsorship->transfersChecked(false);
                $sponsorship->transfersChecked(false);
            })
            ->then(new SponsorshipFellOverdue(null), new OverdueResolved());
    }

    public function testCancelledOneDoesNotFallOverdue(): void
    {
        $this
            ->given(...self::active(), ...[new SponsorshipCancelled(self::year(2027)->end, Initiator::Sponsor)])
            ->when(static fn (Sponsorship $sponsorship) => $sponsorship->transfersChecked(true))
            ->then();
    }

    public function testCancelledYearIsNotRenewedEvenWhenItsInvoiceIsOverdue(): void
    {
        $december = new DateTimeImmutable('2027-12-31T21:59:59Z');
        $this
            ->given(...self::active(), ...[new SponsorshipFellOverdue(null)])
            ->when(static function (Sponsorship $sponsorship) use ($december): void {
                $sponsorship->cancel(Initiator::Sponsor, $december);
                $sponsorship->resume($december);
            })
            ->then(new SponsorshipCancelled(self::year(2027)->end, Initiator::Sponsor), new SponsorshipResumed(self::year(2027)->end));
    }

    public function testCannotBeCancelledWhileFakturoidIssuesTheNextInvoice(): void
    {
        $this
            ->given(...self::active())
            ->when(static fn (Sponsorship $sponsorship) => $sponsorship->cancel(Initiator::Sponsor, new DateTimeImmutable('2027-12-31T22:00:00Z')))
            ->expectsException(SponsorshipRefused::class);
    }

    public function testCannotBeResumedOnceFakturoidHasSkippedTheNextInvoice(): void
    {
        $this
            ->given(...self::active(), ...[new SponsorshipCancelled(self::year(2027)->end, Initiator::Sponsor)])
            ->when(static fn (Sponsorship $sponsorship) => $sponsorship->resume(new DateTimeImmutable('2027-12-31T22:00:00Z')))
            ->expectsException(SponsorshipRefused::class);
    }

    public function testUpgradesStartAtOnceAndAreInvoicedOnce(): void
    {
        $april = new DateTimeImmutable('2027-04-11T15:00:00Z');
        $july = new DateTimeImmutable('2027-07-01T00:00:00Z');
        $this
            ->given(...self::active())
            ->when(static function (Sponsorship $sponsorship) use ($april, $july): void {
                self::assertSame([], $sponsorship->uninvoicedUpgrades());
                $sponsorship->change(self::plan(Tier::SilverCompany), $april);
                self::assertNull($sponsorship->requestedPlan());
                $sponsorship->change(self::plan(Tier::GoldCompany), $july);
                $upgrades = $sponsorship->uninvoicedUpgrades();
                self::assertSame([self::SILVER_2027, self::GOLD_2027], array_keys($upgrades));
                // (3600 - 1200) × 265 / 365, then (6000 - 3600) × 184 / 365, each half rounded on its own
                self::assertSame([1742_47, 1209_87], [$upgrades[self::SILVER_2027]->netAmount, $upgrades[self::GOLD_2027]->netAmount]);

                $sponsorship->upgradeInvoiced(self::SILVER_2027);
                $sponsorship->upgradeInvoiced(self::SILVER_2027);
                self::assertSame([self::GOLD_2027], array_keys($sponsorship->uninvoicedUpgrades()));
            })
            ->then(
                new SponsorshipChanged(self::plan(Tier::SilverCompany), new Period(new DateTimeImmutable('2027-04-11T00:00:00Z'), self::year(2027)->end), Initiator::Sponsor),
                new SponsorshipChanged(self::plan(Tier::GoldCompany), new Period($july, self::year(2027)->end), Initiator::Sponsor),
                new UpgradeInvoiced(self::SILVER_2027),
            );
    }

    public function testChangeAtTheRenewalHasNoExtraInvoice(): void
    {
        $this
            ->given(...self::active(Tier::GoldCompany))
            ->when(static function (Sponsorship $sponsorship): void {
                $sponsorship->change(self::plan(Tier::SilverCompany), new DateTimeImmutable('2027-04-11T00:00:00Z'));
                $sponsorship->periodPaid(self::year(2028));
                self::assertSame([], $sponsorship->uninvoicedUpgrades());
            })
            ->then(
                new SponsorshipChangeScheduled(self::plan(Tier::SilverCompany), self::year(2027)->end),
                new SponsorshipChanged(self::plan(Tier::SilverCompany), self::year(2028), Initiator::Sponsor),
                new SponsorshipRenewed(self::year(2028)),
            );
    }

    public function testCanBeChangedUntilFakturoidIssuesTheInvoice(): void
    {
        $this
            ->given(...self::active())
            ->when(static fn (Sponsorship $sponsorship) => $sponsorship->change(self::plan(Tier::SilverCompany), new DateTimeImmutable('2027-12-31T21:59:59Z')))
            ->then(new SponsorshipChangeScheduled(self::plan(Tier::SilverCompany), self::year(2027)->end));
    }

    /** @param list<object> $given */
    #[DataProvider('refusedChanges')]
    public function testRefusesChange(array $given, Plan $plan, string $now): void
    {
        $this
            ->given(...$given)
            ->when(static fn (Sponsorship $sponsorship) => $sponsorship->change($plan, new DateTimeImmutable($now)))
            ->expectsException(SponsorshipRefused::class);
    }

    /** @return iterable<string, array{list<object>, Plan, string}> */
    public static function refusedChanges(): iterable
    {
        yield 'midnight in Prague, in summer time at the latest' => [self::active(), self::plan(Tier::GoldCompany), '2027-12-31T22:00:00Z'];
        yield 'an amount of the next tier' => [self::active(), new Plan(Tier::BronzeCompany, Frequency::Annual, 3600_00), '2027-04-11T00:00:00Z'];
        yield 'a tier that needs a card' => [self::active(), self::plan(Tier::SmallTeam), '2027-04-11T00:00:00Z'];
        yield 'monthly' => [self::active(), TestPlan::of(Tier::GoldCompany, Frequency::Monthly), '2027-04-11T00:00:00Z'];
        yield 'before the first invoice' => [[self::started(), new SponsorshipActivated(self::year(2027))], self::plan(Tier::GoldCompany), '2027-04-11T00:00:00Z'];
    }

    public function testNothingHappensAfterTheEnd(): void
    {
        $this
            ->given(...self::active(), ...[new SponsorshipEnded(EndReason::NotPaid)])
            ->when(static function (Sponsorship $sponsorship): void {
                $sponsorship->transfersChecked(true);
                $sponsorship->transfersChecked(false);
                $sponsorship->upgradeInvoiced(self::SILVER_2027);
            })
            ->then();
    }

    /** @return list<object> */
    private static function active(Tier $tier = Tier::BronzeCompany): array
    {
        return [self::started($tier), new SponsorshipActivated(self::year(2027)), new FakturoidGeneratorLinked(7)];
    }

    private static function started(Tier $tier = Tier::BronzeCompany): SponsorshipStarted
    {
        return new SponsorshipStarted(self::id(), self::sponsorId(), self::plan($tier), Collection::BankTransfer);
    }

    private static function id(): SponsorshipId
    {
        return SponsorshipId::fromString(self::ID);
    }

    private static function sponsorId(): SponsorId
    {
        return SponsorId::fromString('01941f29-7c00-7000-8000-000000000002');
    }

    private static function plan(Tier $tier): Plan
    {
        return TestPlan::of($tier, Frequency::Annual);
    }

    private static function year(int $year): Period
    {
        return new Period(new DateTimeImmutable($year . '-01-01T00:00:00Z'), new DateTimeImmutable($year + 1 . '-01-01T00:00:00Z'));
    }
}
