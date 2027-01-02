<?php declare(strict_types = 1);

namespace App\Tests\Unit\Sponsorship;

use App\Invoicing\SyncTransfer;
use App\Payment\AbandonOneTimePayment;
use App\Sponsor\SponsorId;
use App\Sponsorship\CheckRenewal;
use App\Sponsorship\Collection;
use App\Sponsorship\EndReason;
use App\Sponsorship\EndUnpaidRenewal;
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
use App\Sponsorship\PortalSponsorship;
use App\Sponsorship\SponsorshipId;
use App\Sponsorship\SponsorshipResponse;
use App\Sponsorship\SponsorshipStatus;
use App\Sponsorship\Tier;
use App\Tests\TestPlan;
use DateTimeImmutable;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesNamespace;
use PHPUnit\Framework\TestCase;

#[CoversClass(PortalSponsorship::class)]
#[CoversClass(CheckRenewal::class)]
#[CoversClass(SyncTransfer::class)]
#[CoversClass(AbandonOneTimePayment::class)]
#[CoversClass(EndUnpaidRenewal::class)]
#[CoversClass(Tier::class)]
#[UsesNamespace('App\Sponsorship')]
final class PortalSponsorshipTest extends TestCase
{
    private const string ID = '01941f29-7c00-7000-8000-000000000001';
    private const string SPONSOR_ID = '01941f29-7c00-7000-8000-000000000002';

    public function testStart(): void
    {
        $id = SponsorshipId::fromString(self::ID);
        $sponsorId = SponsorId::fromString(self::SPONSOR_ID);

        self::assertEquals(
            new PortalSponsorship(self::ID, self::SPONSOR_ID, self::bronze(), 100_00, SponsorshipStatus::Started, collection: Collection::BankTransfer),
            PortalSponsorship::project(null, new SponsorshipStarted($id, $sponsorId, self::bronze(), Collection::BankTransfer), self::now()),
        );
        self::assertEquals(
            new PortalSponsorship(self::ID, self::SPONSOR_ID, null, 50_00, SponsorshipStatus::Started),
            PortalSponsorship::project(null, new OneTimeSponsorshipStarted($id, $sponsorId, 50_00), self::now()),
        );
    }

    public function testOnlyPlansRun(): void
    {
        self::assertTrue(new PortalSponsorship(self::ID, self::SPONSOR_ID, self::bronze(), 100_00, SponsorshipStatus::Active)->isRunningPlan());
        self::assertFalse(new PortalSponsorship(self::ID, self::SPONSOR_ID, self::bronze(), 100_00, SponsorshipStatus::Ended)->isRunningPlan());
        self::assertFalse(new PortalSponsorship(self::ID, self::SPONSOR_ID, null, 50_00, SponsorshipStatus::Active)->isRunningPlan());
    }

    #[DataProvider('logos')]
    public function testIncludesLogo(?Tier $tier, SponsorshipStatus $status, bool $expected): void
    {
        $plan = $tier === null ? null : TestPlan::of($tier, Frequency::Monthly);

        self::assertSame($expected, new PortalSponsorship(self::ID, self::SPONSOR_ID, $plan, 500_00, $status)->includesLogo());
    }

    /** @return iterable<string, array{?Tier, SponsorshipStatus, bool}> */
    public static function logos(): iterable
    {
        yield 'the lowest tier with a logo' => [Tier::BronzeCompany, SponsorshipStatus::Active, true];
        yield 'the highest tier' => [Tier::GoldCompany, SponsorshipStatus::Active, true];
        yield 'a tier without a logo' => [Tier::SmallTeam, SponsorshipStatus::Active, false];
        yield 'one-time' => [null, SponsorshipStatus::Active, false];
        yield 'just paid' => [Tier::BronzeCompany, SponsorshipStatus::Started, true];
        yield 'ended' => [Tier::BronzeCompany, SponsorshipStatus::Ended, false];
    }

    public function testIgnoresEventsBeforeTheStart(): void
    {
        self::assertNull(PortalSponsorship::project(null, new SponsorshipAbandoned(), self::now()));
    }

    #[DataProvider('events')]
    public function testEvent(PortalSponsorship $before, object $event, PortalSponsorship $after): void
    {
        self::assertEquals($after, PortalSponsorship::project($before, $event, self::now()));
    }

    /** @return iterable<string, array{PortalSponsorship, object, PortalSponsorship}> */
    public static function events(): iterable
    {
        $february = new DateTimeImmutable('2027-02-01T00:00:00Z');
        $march = new DateTimeImmutable('2027-03-01T00:00:00Z');
        $next = new Period($february, $march);

        yield 'activated' => [self::row(SponsorshipStatus::Started), new SponsorshipActivated($next), self::row(SponsorshipStatus::Active, $march)];
        yield 'one-time activated' => [self::row(SponsorshipStatus::Started), new SponsorshipActivated(null), self::row(SponsorshipStatus::Active)];
        yield 'abandoned' => [self::row(SponsorshipStatus::Started), new SponsorshipAbandoned(), self::row(SponsorshipStatus::Abandoned)];
        yield 'renewed' => [self::row(SponsorshipStatus::Active, $february), new SponsorshipRenewed($next), self::row(SponsorshipStatus::Active, $march)];
        yield 'renewed late' => [self::row(SponsorshipStatus::Overdue, $february), new SponsorshipRenewed($next), self::row(SponsorshipStatus::Active, $march)];
        yield 'renewed after cancelling' => [self::row(SponsorshipStatus::Cancelled, $february), new SponsorshipRenewed($next), self::row(SponsorshipStatus::Cancelled, $march)];
        yield 'overdue' => [self::row(SponsorshipStatus::Active, $february), new SponsorshipFellOverdue(null), self::row(SponsorshipStatus::Overdue, $february)];
        yield 'changed' => [
            self::row(SponsorshipStatus::Active, $february, self::gold()),
            new SponsorshipChanged(self::gold(), $next, Initiator::Sponsor),
            new PortalSponsorship(self::ID, self::SPONSOR_ID, self::gold(), 500_00, SponsorshipStatus::Active, $march),
        ];
        yield 'change scheduled' => [
            self::row(SponsorshipStatus::Active, $february),
            new SponsorshipChangeScheduled(self::gold(), $february),
            self::row(SponsorshipStatus::Active, $february, self::gold()),
        ];
        yield 'change dropped' => [self::row(SponsorshipStatus::Active, $february, self::gold()), new ScheduledChangeDropped(), self::row(SponsorshipStatus::Active, $february)];
        yield 'cancelled' => [self::row(SponsorshipStatus::Active, $february), new SponsorshipCancelled($february, Initiator::Sponsor), self::row(SponsorshipStatus::Cancelled, $february)];
        yield 'resumed' => [self::row(SponsorshipStatus::Cancelled, $february), new SponsorshipResumed($february), self::row(SponsorshipStatus::Active, $february)];
        yield 'ended without a payment' => [self::row(SponsorshipStatus::Overdue, $february), new SponsorshipEnded(EndReason::NotPaid), self::ended($february, self::now())];
        yield 'ran out after cancelling' => [self::row(SponsorshipStatus::Cancelled, $february), new SponsorshipEnded(EndReason::Cancelled), self::ended($february, $february)];
        yield 'ended before the last day' => [self::row(SponsorshipStatus::Cancelled, $march), new SponsorshipEnded(EndReason::Cancelled), self::ended($march, self::now())];
        $upgrading = self::pending(SponsorshipStatus::Active, $february, self::gold());
        yield 'first debit sent' => [self::row(SponsorshipStatus::Started), new DebitSent(), self::pending(SponsorshipStatus::Pending)];
        yield 'first debit arrived' => [self::pending(SponsorshipStatus::Pending), new SponsorshipActivated($next), self::row(SponsorshipStatus::Active, $march)];
        yield 'upgrade requested' => [
            self::row(SponsorshipStatus::Active, $february),
            new SponsorshipChangeRequested(self::bronze(), self::gold()),
            self::pending(SponsorshipStatus::Active, $february, self::gold(), false),
        ];
        yield 'upgrade paid' => [
            $upgrading,
            new SponsorshipChanged(self::gold(), $next, Initiator::Sponsor),
            new PortalSponsorship(self::ID, self::SPONSOR_ID, self::gold(), 500_00, SponsorshipStatus::Active, $march),
        ];
        yield 'upgrade failed' => [$upgrading, new SponsorshipChangeFailed(), self::row(SponsorshipStatus::Active, $february)];
        yield 'an event the portal does not show' => [self::row(SponsorshipStatus::Started), new StripeSubscriptionLinked('sub_1'), self::row(SponsorshipStatus::Started)];
    }

    public function testLastPlan(): void
    {
        $oneTime = new PortalSponsorship(self::ID, self::SPONSOR_ID, null, 50_00, SponsorshipStatus::Active);
        $gold = new PortalSponsorship(self::ID, self::SPONSOR_ID, self::gold(), 500_00, SponsorshipStatus::Ended);

        self::assertNull(PortalSponsorship::lastPlan([$oneTime]));
        self::assertEquals(self::gold(), PortalSponsorship::lastPlan([self::row(SponsorshipStatus::Ended), $gold, $oneTime]));
    }

    public function testRenewal(): void
    {
        $row = self::row(SponsorshipStatus::Active);

        self::assertEquals(self::bronze(), $row->renewalPlan());
        self::assertEquals(self::gold(), self::row(SponsorshipStatus::Active, scheduledPlan: self::gold())->renewalPlan());
        self::assertEquals(new CheckRenewal(self::ID), $row->renewalCheck());
        self::assertEquals(new SyncTransfer(self::ID), $row->transferSync());
        self::assertEquals(new AbandonOneTimePayment(self::ID), $row->abandonment());
        self::assertEquals(new EndUnpaidRenewal(self::ID), $row->unpaidEnd());
    }

    public function testResponse(): void
    {
        $paidUntil = new DateTimeImmutable('2027-02-01T00:00:00Z');
        $row = new PortalSponsorship(self::ID, self::SPONSOR_ID, self::bronze(), 100_00, SponsorshipStatus::Active, $paidUntil, self::gold(), Collection::Stripe, true, self::silver(), self::now());

        self::assertEquals(new SponsorshipResponse(self::bronze(), 100_00, SponsorshipStatus::Active, $paidUntil, self::gold(), Collection::Stripe, true, self::silver(), self::now()), $row->toResponse());
    }

    public function testRenewsWithin(): void
    {
        $row = self::row(SponsorshipStatus::Active, new DateTimeImmutable('2027-02-15T00:00:00Z'));

        self::assertFalse($row->renewsWithin('14 days', new DateTimeImmutable('2027-01-31T23:59:59Z')));
        self::assertTrue($row->renewsWithin('14 days', new DateTimeImmutable('2027-02-01T00:00:00Z')));
        self::assertFalse(self::row(SponsorshipStatus::Started)->renewsWithin('14 days', new DateTimeImmutable('2027-02-01T00:00:00Z')));
    }

    public function testRunsOutAfterCancelling(): void
    {
        $lastDay = new DateTimeImmutable('2027-02-01T00:00:00Z');

        self::assertTrue(self::row(SponsorshipStatus::Cancelled)->isCancelled());
        self::assertFalse(self::row(SponsorshipStatus::Active)->isCancelled());
        self::assertTrue(self::row(SponsorshipStatus::Cancelled, $lastDay)->hasRunOut($lastDay));
        self::assertFalse(self::row(SponsorshipStatus::Cancelled, $lastDay)->hasRunOut($lastDay->modify('-1 second')));
        self::assertFalse(self::row(SponsorshipStatus::Active, $lastDay)->hasRunOut($lastDay));
    }

    public function testOneTimeSponsorshipIsNotRenewed(): void
    {
        $this->expectException(LogicException::class);

        new PortalSponsorship(self::ID, self::SPONSOR_ID, null, 50_00, SponsorshipStatus::Active)->renewalPlan();
    }

    private static function row(SponsorshipStatus $status, ?DateTimeImmutable $paidUntil = null, ?Plan $scheduledPlan = null): PortalSponsorship
    {
        return new PortalSponsorship(self::ID, self::SPONSOR_ID, self::bronze(), 100_00, $status, $paidUntil, $scheduledPlan);
    }

    private static function ended(DateTimeImmutable $paidUntil, DateTimeImmutable $endedOn): PortalSponsorship
    {
        return new PortalSponsorship(self::ID, self::SPONSOR_ID, self::bronze(), 100_00, SponsorshipStatus::Ended, $paidUntil, endedOn: $endedOn);
    }

    /** When the events are recorded. */
    private static function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('2027-02-02T10:00:00Z');
    }

    private static function pending(SponsorshipStatus $status, ?DateTimeImmutable $paidUntil = null, ?Plan $requestedPlan = null, bool $isDebitSent = true): PortalSponsorship
    {
        return new PortalSponsorship(self::ID, self::SPONSOR_ID, self::bronze(), 100_00, $status, $paidUntil, isDebitSent: $isDebitSent, requestedPlan: $requestedPlan);
    }

    private static function silver(): Plan
    {
        return TestPlan::of(Tier::SilverCompany, Frequency::Monthly);
    }

    private static function bronze(): Plan
    {
        return TestPlan::of(Tier::BronzeCompany, Frequency::Monthly);
    }

    private static function gold(): Plan
    {
        return TestPlan::of(Tier::GoldCompany, Frequency::Monthly);
    }
}
