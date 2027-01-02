<?php declare(strict_types = 1);

namespace App\Tests\Unit\Sponsorship;

use App\Sponsor\SponsorId;
use App\Sponsorship\Collection;
use App\Sponsorship\Ending;
use App\Sponsorship\EndReason;
use App\Sponsorship\Event\DebitSent;
use App\Sponsorship\Event\OneTimeSponsorshipStarted;
use App\Sponsorship\Event\ScheduledChangeDropped;
use App\Sponsorship\Event\SponsorshipAbandoned;
use App\Sponsorship\Event\SponsorshipActivated;
use App\Sponsorship\Event\SponsorshipCancelled;
use App\Sponsorship\Event\SponsorshipChanged;
use App\Sponsorship\Event\SponsorshipChangeFailed;
use App\Sponsorship\Event\SponsorshipChangeRequested;
use App\Sponsorship\Event\SponsorshipChangeScheduled;
use App\Sponsorship\Event\SponsorshipEnded;
use App\Sponsorship\Event\SponsorshipFellOverdue;
use App\Sponsorship\Event\SponsorshipRenewed;
use App\Sponsorship\Event\SponsorshipResumed;
use App\Sponsorship\Event\SponsorshipStarted;
use App\Sponsorship\Event\StripeSubscriptionLinked;
use App\Sponsorship\Frequency;
use App\Sponsorship\Initiator;
use App\Sponsorship\Period;
use App\Sponsorship\Plan;
use App\Sponsorship\ScheduledChange;
use App\Sponsorship\SepaDebit;
use App\Sponsorship\Sponsorship;
use App\Sponsorship\SponsorshipId;
use App\Sponsorship\SponsorshipRefused;
use App\Sponsorship\SponsorshipStatus;
use App\Sponsorship\Tier;
use App\Sponsorship\TransferUpgrade;
use App\Tests\TestPlan;
use DateTimeImmutable;
use LogicException;
use Patchlevel\EventSourcing\Aggregate\AggregateRoot;
use Patchlevel\EventSourcing\PhpUnit\Test\AggregateRootTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(Sponsorship::class)]
#[CoversClass(ScheduledChange::class)]
#[CoversClass(Ending::class)]
#[CoversClass(DebitSent::class)]
#[CoversClass(OneTimeSponsorshipStarted::class)]
#[CoversClass(SponsorshipActivated::class)]
#[CoversClass(SponsorshipCancelled::class)]
#[CoversClass(SponsorshipChanged::class)]
#[CoversClass(SponsorshipChangeRequested::class)]
#[CoversClass(SponsorshipChangeScheduled::class)]
#[CoversClass(SponsorshipEnded::class)]
#[CoversClass(SponsorshipFellOverdue::class)]
#[CoversClass(SponsorshipRenewed::class)]
#[CoversClass(SponsorshipResumed::class)]
#[CoversClass(SponsorshipStarted::class)]
#[CoversClass(StripeSubscriptionLinked::class)]
#[CoversClass(Period::class)]
#[UsesClass(Frequency::class)]
#[UsesClass(Plan::class)]
#[UsesClass(SepaDebit::class)]
#[UsesClass(SponsorshipStatus::class)]
#[UsesClass(Tier::class)]
#[UsesClass(TransferUpgrade::class)]
final class SponsorshipTest extends AggregateRootTestCase
{
    private const string ID = '01941f29-7c00-7000-8000-000000000001';
    private const string SPONSOR_ID = '01941f29-7c00-7000-8000-000000000002';

    /** @return class-string<AggregateRoot> */
    protected function aggregateClass(): string
    {
        return Sponsorship::class;
    }

    public function testStartsWithThePriceOfThePlan(): void
    {
        $this
            ->when(static fn () => Sponsorship::start(self::id(), self::sponsorId(), self::silverAnnually()))
            ->then(new SponsorshipStarted(self::id(), self::sponsorId(), self::silverAnnually(), Collection::Stripe));
    }

    public function testStartsAOneTimeSponsorshipOfTheSmallestAmount(): void
    {
        $this
            ->when(static fn () => Sponsorship::startOneTime(self::id(), self::sponsorId(), 5_00))
            ->then(new OneTimeSponsorshipStarted(self::id(), self::sponsorId(), 5_00));
    }

    public function testRefusesASmallerOneTimeSponsorship(): void
    {
        $this
            ->when(static fn () => Sponsorship::startOneTime(self::id(), self::sponsorId(), 4_99))
            ->expectsException(SponsorshipRefused::class);
    }

    public function testLinksAStripeSubscriptionOnce(): void
    {
        $this
            ->given(self::started())
            ->when(static function (Sponsorship $sponsorship): void {
                $sponsorship->linkStripeSubscription('sub_1');
                $sponsorship->linkStripeSubscription('sub_1');
            })
            ->then(new StripeSubscriptionLinked('sub_1'));
    }

    public function testKnowsItsStripeSubscription(): void
    {
        $this
            ->given(self::started(), new StripeSubscriptionLinked('sub_1'))
            ->when(static function (Sponsorship $sponsorship): void {
                self::assertSame('sub_1', $sponsorship->stripeSubscriptionId());
            })
            ->then();
    }

    public function testHasNoStripeSubscriptionBeforeItIsLinked(): void
    {
        $this
            ->given(self::started())
            ->when(static fn (Sponsorship $sponsorship) => $sponsorship->stripeSubscriptionId())
            ->expectsException(LogicException::class);
    }

    public function testNeverLinksASecondStripeSubscription(): void
    {
        $this
            ->given(self::started(), new StripeSubscriptionLinked('sub_1'))
            ->when(static fn (Sponsorship $sponsorship) => $sponsorship->linkStripeSubscription('sub_2'))
            ->expectsException(LogicException::class);
    }

    public function testOneTimePaymentActivatesOnce(): void
    {
        $this
            ->given(new OneTimeSponsorshipStarted(self::id(), self::sponsorId(), 50_00))
            ->when(static function (Sponsorship $sponsorship): void {
                $sponsorship->oneTimePaymentArrived();
                $sponsorship->oneTimePaymentArrived();
            })
            ->then(new SponsorshipActivated(null));
    }

    public function testFirstPaymentActivatesOnce(): void
    {
        $this
            ->given(self::started())
            ->when(static function (Sponsorship $sponsorship): void {
                $sponsorship->periodPaid(self::january());
                $sponsorship->periodPaid(self::january());
            })
            ->then(new SponsorshipActivated(self::january()));
    }

    public function testNextPeriodRenewsOnce(): void
    {
        $this
            ->given(...self::active())
            ->when(static function (Sponsorship $sponsorship): void {
                $sponsorship->periodPaid(self::february());
                $sponsorship->periodPaid(self::february());
            })
            ->then(new SponsorshipRenewed(self::february()));
    }

    public function testRenewalStartsTheScheduledChange(): void
    {
        $this
            ->given(...self::active(), ...[new SponsorshipChangeScheduled(self::smallTeam(), self::january()->end)])
            ->when(static function (Sponsorship $sponsorship): void {
                $sponsorship->periodPaid(self::february());
                $sponsorship->periodPaid(self::march());
            })
            ->then(
                new SponsorshipChanged(self::smallTeam(), self::february(), Initiator::Sponsor),
                new SponsorshipRenewed(self::february()),
                new SponsorshipRenewed(self::march()),
            );
    }

    public function testLateRenewalEndsTheOverdueState(): void
    {
        $this
            ->given(...self::active(), ...[new SponsorshipFellOverdue(null)])
            ->when(static function (Sponsorship $sponsorship): void {
                $sponsorship->periodPaid(self::february());
                $sponsorship->change(self::gold(), new DateTimeImmutable('2027-02-10T00:00:00Z'));
            })
            ->then(
                new SponsorshipRenewed(self::february()),
                new SponsorshipChangeRequested(self::bronze(), self::gold()),
            );
    }

    public function testCancelledSponsorshipStaysCancelledWhenAnotherPaymentArrives(): void
    {
        $this
            ->given(...self::cancelled())
            ->when(static function (Sponsorship $sponsorship): void {
                $sponsorship->renewalFailed(null);
                $sponsorship->periodPaid(self::february());
                $sponsorship->cancel(Initiator::Sponsor, self::midJanuary());
            })
            ->then(new SponsorshipRenewed(self::february()));
    }

    public function testFailedRenewalMakesItOverdue(): void
    {
        $nextAttempt = new DateTimeImmutable('2027-02-04T00:00:00Z');
        $this
            ->given(...self::active())
            ->when(static fn (Sponsorship $sponsorship) => $sponsorship->renewalFailed($nextAttempt))
            ->then(new SponsorshipFellOverdue($nextAttempt));
    }

    public function testFirstPaymentIsAbandonedOnce(): void
    {
        $this
            ->given(self::started())
            ->when(static function (Sponsorship $sponsorship): void {
                $sponsorship->firstPaymentAbandoned();
                $sponsorship->firstPaymentAbandoned();
            })
            ->then(new SponsorshipAbandoned());
    }

    public function testUpgradeStartsWhenItIsPaid(): void
    {
        $this
            ->given(...self::active())
            ->when(static function (Sponsorship $sponsorship): void {
                $sponsorship->change(self::gold(), self::midJanuary());
                $sponsorship->changedInStripe(self::gold(), self::january(), self::midJanuary());
                $sponsorship->changePaid(self::january());
                $sponsorship->changePaid(self::january());
                $sponsorship->changedInStripe(self::gold(), self::january(), self::midJanuary());
            })
            ->then(
                new SponsorshipChangeRequested(self::bronze(), self::gold()),
                new SponsorshipChanged(self::gold(), self::january(), Initiator::Sponsor),
            );
    }

    public function testUpgradeCanBeTriedAgainAfterItsPaymentFailed(): void
    {
        $this
            ->given(...self::active(), ...[new SponsorshipChangeRequested(self::bronze(), self::gold())])
            ->when(static function (Sponsorship $sponsorship): void {
                $sponsorship->changePaymentFailed();
                $sponsorship->changePaymentFailed();
                $sponsorship->change(self::gold(), self::midJanuary());
            })
            ->then(
                new SponsorshipChangeFailed(),
                new SponsorshipChangeRequested(self::bronze(), self::gold()),
            );
    }

    public function testAnotherChoiceReplacesAnUnpaidUpgrade(): void
    {
        $this
            ->given(...self::active(), ...[new SponsorshipChangeRequested(self::bronze(), self::gold())])
            ->when(static function (Sponsorship $sponsorship): void {
                self::assertEquals(self::gold(), $sponsorship->requestedPlan());
                $sponsorship->change(self::smallTeam(), self::midJanuary());
                self::assertNull($sponsorship->requestedPlan());
            })
            ->then(
                new SponsorshipChangeFailed(),
                new SponsorshipChangeScheduled(self::smallTeam(), self::january()->end),
            );
    }

    public function testUpgradeDropsTheScheduledChange(): void
    {
        $this
            ->given(...self::active(), ...[new SponsorshipChangeScheduled(self::smallTeam(), self::january()->end)])
            ->when(static function (Sponsorship $sponsorship): void {
                $sponsorship->change(self::gold(), self::midJanuary());
                $sponsorship->changePaymentFailed();
                $sponsorship->periodPaid(self::february());
            })
            ->then(
                new ScheduledChangeDropped(),
                new SponsorshipChangeRequested(self::bronze(), self::gold()),
                new SponsorshipChangeFailed(),
                new SponsorshipRenewed(self::february()),
            );
    }

    public function testUpgradeIsChargedUntilADayBeforeTheRenewal(): void
    {
        $this
            ->given(...self::active())
            ->when(static fn (Sponsorship $sponsorship) => $sponsorship->change(self::gold(), new DateTimeImmutable('2027-01-31T00:00:00Z')))
            ->then(new SponsorshipChangeRequested(self::bronze(), self::gold()));
    }

    public function testUpgradeForLessThanAEuroWaitsForTheRenewal(): void
    {
        $raised = new Plan(Tier::BronzeCompany, Frequency::Monthly, 101_00);
        $this
            ->given(...self::active())
            ->when(static function (Sponsorship $sponsorship) use ($raised): void {
                $sponsorship->change($raised, new DateTimeImmutable('2027-01-01T23:59:59Z'));
                $sponsorship->change($raised, new DateTimeImmutable('2027-01-02T00:00:00Z'));
            })
            ->then(
                new SponsorshipChangeRequested(self::bronze(), $raised),
                new SponsorshipChangeFailed(),
                new SponsorshipChangeScheduled($raised, self::january()->end),
            );
    }

    public function testAmountHasToBelongToTheTier(): void
    {
        $this
            ->when(static fn () => Sponsorship::start(self::id(), self::sponsorId(), new Plan(Tier::BronzeCompany, Frequency::Monthly, 300_00)))
            ->expectsException(SponsorshipRefused::class);
    }

    public function testAmountHasToBelongToTheNewTier(): void
    {
        $this
            ->given(...self::active())
            ->when(static fn (Sponsorship $sponsorship) => $sponsorship->change(new Plan(Tier::SilverCompany, Frequency::Monthly, 299_00), self::midJanuary()))
            ->expectsException(SponsorshipRefused::class);
    }

    public function testUpgradeOnTheLastDayWaitsForTheRenewal(): void
    {
        $this
            ->given(...self::active())
            ->when(static fn (Sponsorship $sponsorship) => $sponsorship->change(self::gold(), new DateTimeImmutable('2027-01-31T00:00:01Z')))
            ->then(new SponsorshipChangeScheduled(self::gold(), self::january()->end));
    }

    public function testNothingCanBeChangedWhileStripeRenewsIt(): void
    {
        $this
            ->given(...self::active())
            ->when(static fn (Sponsorship $sponsorship) => $sponsorship->change(self::smallTeam(), self::january()->end))
            ->expectsException(SponsorshipRefused::class);
    }

    public function testScheduledChangeCannotBeDroppedWhileStripeRenewsIt(): void
    {
        $this
            ->given(...self::active(), ...[new SponsorshipChangeScheduled(self::smallTeam(), self::january()->end)])
            ->when(static fn (Sponsorship $sponsorship) => $sponsorship->dropScheduledChange(self::january()->end))
            ->expectsException(SponsorshipRefused::class);
    }

    public function testDowngradeWaitsForTheNextRenewal(): void
    {
        $this
            ->given(...self::active())
            ->when(static function (Sponsorship $sponsorship): void {
                $sponsorship->change(self::smallTeam(), self::midJanuary());
                $sponsorship->changedInStripe(self::smallTeam(), self::february(), self::midJanuary());
            })
            ->then(new SponsorshipChangeScheduled(self::smallTeam(), self::january()->end));
    }

    public function testScheduledChangeIsDroppedOnce(): void
    {
        $this
            ->given(...self::active(), ...[new SponsorshipChangeScheduled(self::smallTeam(), self::january()->end)])
            ->when(static function (Sponsorship $sponsorship): void {
                $sponsorship->dropScheduledChange(self::midJanuary());
                $sponsorship->periodPaid(self::february());
            })
            ->then(new ScheduledChangeDropped(), new SponsorshipRenewed(self::february()));
    }

    /** @param list<object> $given */
    #[DataProvider('scheduledChanges')]
    public function testSaysWhatChangeIsScheduled(array $given, ?ScheduledChange $change): void
    {
        $this
            ->given(...$given)
            ->when(static fn (Sponsorship $sponsorship) => self::assertEquals($change, $sponsorship->scheduledChange()))
            ->then();
    }

    /** @return iterable<string, array{list<object>, ?ScheduledChange}> */
    public static function scheduledChanges(): iterable
    {
        $end = self::january()->end;
        $scheduled = [...self::active(), new SponsorshipChangeScheduled(self::smallTeam(), $end)];
        $dropped = [...$scheduled, new ScheduledChangeDropped()];

        yield 'not paid yet' => [[self::started()], null];
        yield 'active' => [self::active(), null];
        yield 'scheduled' => [$scheduled, new ScheduledChange(self::smallTeam(), $end, 1)];
        yield 'dropped' => [$dropped, null];
        yield 'scheduled again' => [[...$dropped, new SponsorshipChangeScheduled(self::smallTeam(), $end)], new ScheduledChange(self::smallTeam(), $end, 2)];
    }

    /** @param list<object> $given */
    #[DataProvider('refusedChanges')]
    public function testRefusesChange(array $given, Plan $plan): void
    {
        $this
            ->given(...$given)
            ->when(static fn (Sponsorship $sponsorship) => $sponsorship->change($plan, self::midJanuary()))
            ->expectsException(SponsorshipRefused::class);
    }

    /** @return iterable<string, array{list<object>, Plan}> */
    public static function refusedChanges(): iterable
    {
        yield 'before the first payment' => [[self::started()], self::gold()];
        yield 'overdue' => [[...self::active(), new SponsorshipFellOverdue(null)], self::gold()];
        yield 'cancelled' => [self::cancelled(), self::gold()];
        yield 'one-time' => [self::paidOneTime(), self::gold()];
        yield 'the current plan' => [self::active(), self::bronze()];
    }

    public function testDebitIsSentOnceUntilItFails(): void
    {
        $this
            ->given(...self::active())
            ->when(static function (Sponsorship $sponsorship): void {
                $sponsorship->debitSent();
                $sponsorship->debitSent();
                $sponsorship->renewalFailed(null);
                $sponsorship->debitSent();
            })
            ->then(new DebitSent(), new SponsorshipFellOverdue(null), new DebitSent());
    }

    /** @param list<object> $given */
    #[DataProvider('debits')]
    public function testKnowsWhetherADebitIsOnItsWay(array $given, bool $expected): void
    {
        $this
            ->given(...$given)
            ->when(static function (Sponsorship $sponsorship) use ($expected): void {
                self::assertSame($expected, $sponsorship->isDebitSent());
                self::assertSame($expected, $sponsorship->isPaymentDue(self::midJanuary()));
            })
            ->then();
    }

    /** @return iterable<string, array{list<object>, bool}> */
    public static function debits(): iterable
    {
        $upgrade = [...self::active(), new SponsorshipChangeRequested(self::bronze(), self::gold()), new DebitSent()];

        yield 'none' => [self::active(), false];
        yield 'first' => [[self::started(), new DebitSent()], true];
        yield 'first, while the subscription is linked' => [[self::started(), new StripeSubscriptionLinked('sub_1'), new DebitSent()], true];
        yield 'first arrived' => [[self::started(), new DebitSent(), new SponsorshipActivated(self::january())], false];
        yield 'first failed' => [[self::started(), new DebitSent(), new SponsorshipAbandoned()], false];
        yield 'renewal arrived' => [[...self::active(), new DebitSent(), new SponsorshipRenewed(self::february())], false];
        yield 'renewal failed' => [[...self::active(), new DebitSent(), new SponsorshipFellOverdue(null)], false];
        yield 'upgrade' => [$upgrade, true];
        yield 'cancelled in the Dashboard meanwhile' => [[...$upgrade, new SponsorshipCancelled(self::january()->end, Initiator::PHPStan), new SponsorshipResumed(self::january()->end)], true];
        yield 'upgrade arrived' => [[...$upgrade, new SponsorshipChanged(self::gold(), self::january(), Initiator::Sponsor)], false];
        yield 'upgrade failed' => [[...$upgrade, new SponsorshipChangeFailed()], false];
        yield 'ended' => [[...$upgrade, new SponsorshipEnded(EndReason::Cancelled)], false];
    }

    public function testPaymentIsDueFromTheRenewal(): void
    {
        $this
            ->given(...self::active())
            ->when(static function (Sponsorship $sponsorship): void {
                self::assertFalse($sponsorship->isPaymentDue(self::january()->end->modify('-1 second')));
                self::assertTrue($sponsorship->isPaymentDue(self::january()->end));
            })
            ->then();
    }

    public function testSponsorCannotChangeWhatADebitPaysFor(): void
    {
        $this
            ->given(...self::active(), ...[new DebitSent()])
            ->when(static fn (Sponsorship $sponsorship) => $sponsorship->change(self::smallTeam(), self::midJanuary()))
            ->expectsException(SponsorshipRefused::class);
    }

    public function testSponsorCannotCancelWhileADebitIsOnItsWay(): void
    {
        $this
            ->given(...self::active(), ...[new DebitSent()])
            ->when(static fn (Sponsorship $sponsorship) => $sponsorship->cancel(Initiator::Sponsor, self::midJanuary()))
            ->expectsException(SponsorshipRefused::class);
    }

    public function testWeCanCancelWhileADebitIsOnItsWay(): void
    {
        $this
            ->given(...self::active(), ...[new DebitSent()])
            ->when(static fn (Sponsorship $sponsorship) => $sponsorship->cancellationReported(Initiator::PHPStan, self::midJanuary()))
            ->then(new SponsorshipCancelled(self::january()->end, Initiator::PHPStan));
    }

    public function testDebitPaysOnlyForAnnualSponsorships(): void
    {
        $this
            ->given(...self::active())
            ->when(static fn (Sponsorship $sponsorship) => $sponsorship->change(self::gold(), self::midJanuary(), true))
            ->expectsException(SponsorshipRefused::class);
    }

    /** A card pays for the same upgrade until the last day. */
    public function testUpgradeByDebitWaitsForTheRenewalInTheLastTwoWeeks(): void
    {
        $year = new Period(new DateTimeImmutable('2027-01-01T00:00:00Z'), new DateTimeImmutable('2028-01-01T00:00:00Z'));
        $bronze = TestPlan::of(Tier::BronzeCompany, Frequency::Annual);
        $silver = self::silverAnnually();
        $this
            ->given(new SponsorshipStarted(self::id(), self::sponsorId(), $bronze, Collection::Stripe), new SponsorshipActivated($year))
            ->when(static function (Sponsorship $sponsorship) use ($silver): void {
                $sponsorship->change($silver, new DateTimeImmutable('2027-12-18T00:00:01Z'), true);
                $sponsorship->change($silver, new DateTimeImmutable('2027-12-18T00:00:00Z'), true);
            })
            ->then(
                new SponsorshipChangeScheduled($silver, $year->end),
                new ScheduledChangeDropped(),
                new SponsorshipChangeRequested($bronze, $silver),
            );
    }

    public function testKnowsItsPlan(): void
    {
        $this
            ->given(...self::active())
            ->when(static function (Sponsorship $sponsorship): void {
                self::assertEquals(self::bronze(), $sponsorship->plan());
            })
            ->then();
    }

    public function testRecordsAChangeWeMadeInStripe(): void
    {
        $this
            ->given(...self::active())
            ->when(static function (Sponsorship $sponsorship): void {
                $sponsorship->changedInStripe(self::bronze(), self::january(), self::midJanuary());
                $sponsorship->changedInStripe(self::smallTeam(), self::january(), self::midJanuary());
            })
            ->then(new SponsorshipChanged(self::smallTeam(), self::january(), Initiator::PHPStan));
    }

    public function testAChangeWeMadeInStripeDoesNotPayForTheRenewal(): void
    {
        $lastDay = self::january()->end;
        $this
            ->given(...self::active())
            ->when(static function (Sponsorship $sponsorship) use ($lastDay): void {
                $sponsorship->changedInStripe(self::smallTeam(), self::february(), $lastDay);
                $sponsorship->periodPaid(self::february());
            })
            ->then(
                new SponsorshipChanged(self::smallTeam(), new Period($lastDay, $lastDay), Initiator::PHPStan),
                new SponsorshipRenewed(self::february()),
            );
    }

    public function testOneTimeSponsorshipIsNotChangedInStripe(): void
    {
        $this
            ->given(...self::paidOneTime())
            ->when(static fn (Sponsorship $sponsorship) => $sponsorship->changedInStripe(self::smallTeam(), self::january(), self::midJanuary()))
            ->then();
    }

    public function testCancelsOnceOnTheLastPaidDay(): void
    {
        $this
            ->given(...self::active())
            ->when(static function (Sponsorship $sponsorship): void {
                $sponsorship->cancel(Initiator::PHPStan, self::midJanuary());
                $sponsorship->cancel(Initiator::Sponsor, self::midJanuary());
            })
            ->then(new SponsorshipCancelled(self::january()->end, Initiator::PHPStan));
    }

    public function testCancellingDropsTheScheduledChange(): void
    {
        $this
            ->given(...self::active(), ...[new SponsorshipChangeScheduled(self::smallTeam(), self::january()->end)])
            ->when(static fn (Sponsorship $sponsorship) => $sponsorship->cancel(Initiator::Sponsor, self::midJanuary()))
            ->then(new ScheduledChangeDropped(), new SponsorshipCancelled(self::january()->end, Initiator::Sponsor));
    }

    /** @param list<object> $given */
    #[DataProvider('unpaidRenewals')]
    public function testCancellingAfterThePaidPeriodEndsIt(array $given): void
    {
        $this
            ->given(...$given)
            ->when(static fn (Sponsorship $sponsorship) => $sponsorship->cancel(Initiator::Sponsor, self::january()->end))
            ->then(new SponsorshipEnded(EndReason::Cancelled));
    }

    /** @return iterable<string, array{list<object>}> */
    public static function unpaidRenewals(): iterable
    {
        yield 'Stripe has just drafted the invoice' => [[...self::active(), new SponsorshipChangeScheduled(self::smallTeam(), self::january()->end)]];
        yield 'the card was declined' => [[...self::active(), new SponsorshipFellOverdue(null)]];
    }

    public function testFollowsWhatWeDoInStripe(): void
    {
        $this
            ->given(...self::active())
            ->when(static function (Sponsorship $sponsorship): void {
                $sponsorship->cancellationReported(null, self::midJanuary());
                $sponsorship->cancellationReported(Initiator::PHPStan, self::midJanuary());
                $sponsorship->cancellationReported(Initiator::PHPStan, self::midJanuary());
                self::assertNotNull($sponsorship->ending());
                $sponsorship->cancellationReported(null, self::midJanuary());
                $sponsorship->cancellationReported(null, self::midJanuary());
            })
            ->then(new SponsorshipCancelled(self::january()->end, Initiator::PHPStan), new SponsorshipResumed(self::january()->end));
    }

    /** @param list<object> $given */
    #[DataProvider('beforeTheNextPayment')]
    public function testCancellationInStripeWaitsForThePaymentOnceThePeriodIsOver(array $given, ?Initiator $cancelledBy): void
    {
        $this
            ->given(...$given)
            ->when(static fn (Sponsorship $sponsorship) => $sponsorship->cancellationReported($cancelledBy, self::january()->end))
            ->then();
    }

    /** @return iterable<string, array{list<object>, ?Initiator}> */
    public static function beforeTheNextPayment(): iterable
    {
        yield 'cancelled while the card is charged again' => [[...self::active(), new SponsorshipFellOverdue(null)], Initiator::PHPStan];
        yield 'late news about resuming' => [self::cancelled(), null];
    }

    /** @param list<object> $given */
    #[DataProvider('endings')]
    public function testSaysHowItEnds(array $given, ?Ending $ending): void
    {
        $this
            ->given(...$given)
            ->when(static fn (Sponsorship $sponsorship) => self::assertEquals($ending, $sponsorship->ending()))
            ->then();
    }

    /** @return iterable<string, array{list<object>, ?Ending}> */
    public static function endings(): iterable
    {
        $resumed = [...self::cancelled(), new SponsorshipResumed(self::january()->end)];
        $cancelledAgain = [...$resumed, new SponsorshipCancelled(self::january()->end, Initiator::Sponsor)];

        yield 'active' => [self::active(), null];
        yield 'cancelled' => [self::cancelled(), new Ending(Tier::BronzeCompany, self::january()->end, null, 1)];
        yield 'resumed' => [$resumed, null];
        yield 'cancelled again' => [$cancelledAgain, new Ending(Tier::BronzeCompany, self::january()->end, null, 2)];
        yield 'ended' => [[...$cancelledAgain, new SponsorshipEnded(EndReason::Cancelled)], new Ending(Tier::BronzeCompany, self::january()->end, EndReason::Cancelled, 2)];
        yield 'not paid' => [[...self::active(), new SponsorshipEnded(EndReason::NotPaid)], new Ending(Tier::BronzeCompany, self::january()->end, EndReason::NotPaid, 0)];
        yield 'abandoned' => [[self::started(), new SponsorshipAbandoned()], null];
        yield 'one-time' => [[...self::paidOneTime(), new SponsorshipEnded(EndReason::DisputeLost)], null];
    }

    /** @param list<object> $given */
    #[DataProvider('notCancellable')]
    public function testRefusesToCancel(array $given): void
    {
        $this
            ->given(...$given)
            ->when(static fn (Sponsorship $sponsorship) => $sponsorship->cancel(Initiator::Sponsor, self::midJanuary()))
            ->expectsException(SponsorshipRefused::class);
    }

    /** @return iterable<string, array{list<object>}> */
    public static function notCancellable(): iterable
    {
        yield 'before the first payment' => [[self::started()]];
        yield 'one-time' => [self::paidOneTime()];
        yield 'ended' => [[...self::active(), new SponsorshipEnded(EndReason::NotPaid)]];
    }

    public function testResumesUntilTheLastMoment(): void
    {
        $this
            ->given(...self::cancelled())
            ->when(static function (Sponsorship $sponsorship): void {
                $sponsorship->resume(new DateTimeImmutable('2027-01-31T23:59:59Z'));
                $sponsorship->change(self::gold(), self::midJanuary());
            })
            ->then(
                new SponsorshipResumed(self::january()->end),
                new SponsorshipChangeRequested(self::bronze(), self::gold()),
            );
    }

    /** @param list<object> $given */
    #[DataProvider('notResumable')]
    public function testRefusesToResume(array $given, string $now): void
    {
        $this
            ->given(...$given)
            ->when(static fn (Sponsorship $sponsorship) => $sponsorship->resume(new DateTimeImmutable($now)))
            ->expectsException(SponsorshipRefused::class);
    }

    /** @return iterable<string, array{list<object>, string}> */
    public static function notResumable(): iterable
    {
        yield 'not cancelled' => [self::active(), '2027-01-15T00:00:00Z'];
        yield 'ended' => [[...self::cancelled(), new SponsorshipEnded(EndReason::Cancelled)], '2027-01-15T00:00:00Z'];
        yield 'the period is over' => [self::cancelled(), '2027-02-01T00:00:00Z'];
    }

    public function testNothingToDropIsRefused(): void
    {
        $this
            ->given(...self::active())
            ->when(static fn (Sponsorship $sponsorship) => $sponsorship->dropScheduledChange(self::midJanuary()))
            ->expectsException(SponsorshipRefused::class);
    }

    /** @param list<object> $given */
    #[DataProvider('running')]
    public function testEndsOnce(array $given): void
    {
        $this
            ->given(...$given)
            ->when(static function (Sponsorship $sponsorship): void {
                $sponsorship->end(EndReason::DisputeLost);
                $sponsorship->end(EndReason::Cancelled);
            })
            ->then(new SponsorshipEnded(EndReason::DisputeLost));
    }

    /** @return iterable<string, array{list<object>}> */
    public static function running(): iterable
    {
        yield 'active' => [self::active()];
        yield 'overdue' => [[...self::active(), new SponsorshipFellOverdue(null)]];
        yield 'cancelled' => [self::cancelled()];
        yield 'one-time' => [self::paidOneTime()];
    }

    public function testNothingFromStripeRevivesAnEndedSponsorship(): void
    {
        $this
            ->given(...self::active(), ...[
                new SponsorshipChangeRequested(self::bronze(), self::gold()),
                new SponsorshipEnded(EndReason::NotPaid),
            ])
            ->when(static function (Sponsorship $sponsorship): void {
                $sponsorship->periodPaid(self::february());
                $sponsorship->renewalFailed(null);
                $sponsorship->changedInStripe(self::smallTeam(), self::february(), self::midJanuary());
                $sponsorship->changePaid(self::february());
                $sponsorship->changePaymentFailed();
                $sponsorship->oneTimePaymentArrived();
                $sponsorship->firstPaymentAbandoned();
            })
            ->then();
    }

    private static function midJanuary(): DateTimeImmutable
    {
        return new DateTimeImmutable('2027-01-16T12:00:00Z');
    }

    /** @return list<object> */
    private static function active(): array
    {
        return [self::started(), new SponsorshipActivated(self::january())];
    }

    /** @return list<object> */
    private static function cancelled(): array
    {
        return [...self::active(), new SponsorshipCancelled(self::january()->end, Initiator::Sponsor)];
    }

    /** @return list<object> */
    private static function paidOneTime(): array
    {
        return [new OneTimeSponsorshipStarted(self::id(), self::sponsorId(), 50_00), new SponsorshipActivated(null)];
    }

    private static function started(): SponsorshipStarted
    {
        return new SponsorshipStarted(self::id(), self::sponsorId(), self::bronze(), Collection::Stripe);
    }

    private static function id(): SponsorshipId
    {
        return SponsorshipId::fromString(self::ID);
    }

    private static function sponsorId(): SponsorId
    {
        return SponsorId::fromString(self::SPONSOR_ID);
    }

    private static function smallTeam(): Plan
    {
        return TestPlan::of(Tier::SmallTeam, Frequency::Monthly);
    }

    private static function bronze(): Plan
    {
        return TestPlan::of(Tier::BronzeCompany, Frequency::Monthly);
    }

    private static function gold(): Plan
    {
        return TestPlan::of(Tier::GoldCompany, Frequency::Monthly);
    }

    private static function silverAnnually(): Plan
    {
        return TestPlan::of(Tier::SilverCompany, Frequency::Annual);
    }

    private static function january(): Period
    {
        return new Period(new DateTimeImmutable('2027-01-01T00:00:00Z'), new DateTimeImmutable('2027-02-01T00:00:00Z'));
    }

    private static function february(): Period
    {
        return new Period(new DateTimeImmutable('2027-02-01T00:00:00Z'), new DateTimeImmutable('2027-03-01T00:00:00Z'));
    }

    private static function march(): Period
    {
        return new Period(new DateTimeImmutable('2027-03-01T00:00:00Z'), new DateTimeImmutable('2027-04-01T00:00:00Z'));
    }

    #[DataProvider('bothKinds')]
    public function testKnowsItsSponsor(SponsorshipStarted | OneTimeSponsorshipStarted $started): void
    {
        $this
            ->given($started)
            ->when(static function (Sponsorship $sponsorship): void {
                self::assertSame(self::SPONSOR_ID, $sponsorship->sponsorId()->toString());
            })
            ->then();
    }

    /** @return iterable<array{SponsorshipStarted|OneTimeSponsorshipStarted}> */
    public static function bothKinds(): iterable
    {
        $id = SponsorshipId::fromString(self::ID);
        $sponsorId = SponsorId::fromString(self::SPONSOR_ID);

        yield [new SponsorshipStarted($id, $sponsorId, TestPlan::of(Tier::SmallTeam, Frequency::Monthly), Collection::Stripe)];
        yield [new OneTimeSponsorshipStarted($id, $sponsorId, 5_00)];
    }

    public function testScheduledChangeOfAnEndedSponsorshipCannotBeDropped(): void
    {
        $this
            ->given(...self::active(), ...[
                new SponsorshipChangeScheduled(self::smallTeam(), self::january()->end),
                new SponsorshipEnded(EndReason::DisputeLost),
            ])
            ->when(static fn (Sponsorship $sponsorship) => $sponsorship->dropScheduledChange(self::midJanuary()))
            ->expectsException(SponsorshipRefused::class);
    }
}
