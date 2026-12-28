<?php declare(strict_types = 1);

namespace App\Tests\Unit\Sponsorship;

use App\Sponsorship\EndReason;
use App\Sponsorship\Event\DebitSent;
use App\Sponsorship\Event\FakturoidGeneratorLinked;
use App\Sponsorship\Event\OverdueResolved;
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
use App\Sponsorship\Event\StripeSubscriptionLinked;
use App\Sponsorship\Event\UpgradeInvoiced;
use App\Sponsorship\Frequency;
use App\Sponsorship\Initiator;
use App\Sponsorship\Period;
use App\Sponsorship\SponsorshipStatus;
use App\Sponsorship\Tier;
use App\Tests\TestPlan;
use DateTimeImmutable;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesNamespace;
use PHPUnit\Framework\TestCase;

#[CoversClass(SponsorshipStatus::class)]
#[UsesNamespace('App\Sponsorship')]
final class SponsorshipStatusTest extends TestCase
{
    public function testIsRunning(): void
    {
        self::assertSame(
            [SponsorshipStatus::Pending, SponsorshipStatus::Active, SponsorshipStatus::Overdue, SponsorshipStatus::Cancelled],
            array_values(array_filter(SponsorshipStatus::cases(), static fn (SponsorshipStatus $status) => $status->isRunning())),
        );
    }

    #[DataProvider('transitions')]
    public function testTransition(SponsorshipStatus $from, object $event, ?SponsorshipStatus $to): void
    {
        self::assertSame($to !== null, $from->allows($event::class));
        if ($to === null) {
            $this->expectExceptionObject(new LogicException(sprintf('%s cannot happen to a sponsorship that is %s.', $event::class, $from->value)));
        }

        self::assertSame($to, $from->after($event));
    }

    #[DataProvider('eventsAndDebits')]
    public function testDebitIsSentAfter(object $event, bool $before, bool $expected): void
    {
        self::assertSame($expected, SponsorshipStatus::isDebitSentAfter($event, $before));
    }

    /** @return iterable<array{object, bool, bool}> */
    public static function eventsAndDebits(): iterable
    {
        $end = new DateTimeImmutable('2027-02-01T00:00:00Z');
        $period = new Period(new DateTimeImmutable('2027-01-01T00:00:00Z'), $end);
        $plan = TestPlan::of(Tier::BronzeCompany, Frequency::Annual);

        yield [new DebitSent(), false, true];
        yield [new SponsorshipActivated($period), true, false];
        yield [new SponsorshipAbandoned(), true, false];
        yield [new SponsorshipRenewed($period), true, false];
        yield [new SponsorshipFellOverdue(null), true, false];
        yield [new SponsorshipChanged($plan, $period, Initiator::Sponsor), true, false];
        yield [new SponsorshipChangeFailed(), true, false];
        yield [new SponsorshipEnded(EndReason::Cancelled), true, false];
        yield [new SponsorshipCancelled($end, Initiator::PHPStan), true, true];
        yield [new SponsorshipCancelled($end, Initiator::PHPStan), false, false];
    }

    /** @return iterable<string, array{SponsorshipStatus, object, ?SponsorshipStatus}> null where the event is not allowed */
    public static function transitions(): iterable
    {
        $start = new DateTimeImmutable('2027-01-01T00:00:00Z');
        $end = new DateTimeImmutable('2027-02-01T00:00:00Z');
        $period = new Period($start, $end);
        $plan = TestPlan::of(Tier::BronzeCompany, Frequency::Monthly);

        $s = SponsorshipStatus::Started;
        $p = SponsorshipStatus::Pending;
        $a = SponsorshipStatus::Active;
        $o = SponsorshipStatus::Overdue;
        $c = SponsorshipStatus::Cancelled;
        $e = SponsorshipStatus::Ended;
        $x = SponsorshipStatus::Abandoned;
        $statuses = [$s, $p, $a, $o, $c, $e, $x];

        // after each event, by the status before it: started, pending, active, overdue, cancelled, ended, abandoned
        $table = [
            [new StripeSubscriptionLinked('sub_1'), [$s, null, null, null, null, null, null]],
            [new FakturoidGeneratorLinked(1), [null, null, $a, $o, $c, null, null]],
            [new UpgradeInvoiced('x'), [null, null, $a, $o, $c, null, null]],
            [new OverdueResolved(), [null, null, null, $a, null, null, null]],
            [new SponsorshipActivated($period), [$a, $a, null, null, null, null, null]],
            [new SponsorshipAbandoned(), [$x, $x, null, null, null, null, null]],
            [new DebitSent(), [$p, null, $a, $o, null, null, null]],
            [new SponsorshipRenewed($period), [null, null, $a, $a, $c, null, null]],
            [new SponsorshipFellOverdue(null), [null, null, $o, $o, null, null, null]],
            [new SponsorshipChangeRequested($plan, $plan), [null, null, $a, null, null, null, null]],
            [new SponsorshipChanged($plan, $period, Initiator::Sponsor), [null, null, $a, $o, $c, null, null]],
            [new SponsorshipChangeFailed(), [null, null, $a, $o, $c, null, null]],
            [new SponsorshipChangeScheduled($plan, $end), [null, null, $a, null, null, null, null]],
            [new ScheduledChangeDropped(), [null, null, $a, $o, null, null, null]],
            [new SponsorshipCancelled($end, Initiator::Sponsor), [null, null, $c, $c, null, null, null]],
            [new SponsorshipResumed($end), [null, null, null, null, $a, null, null]],
            [new SponsorshipEnded(EndReason::Cancelled), [null, null, $e, $e, $e, null, null]],
        ];
        foreach ($table as [$event, $after]) {
            foreach ($statuses as $i => $from) {
                yield sprintf('%s: %s', $from->value, $event::class) => [$from, $event, $after[$i]];
            }
        }
    }
}
