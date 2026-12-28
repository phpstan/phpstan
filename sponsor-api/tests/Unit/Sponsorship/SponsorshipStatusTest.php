<?php declare(strict_types = 1);

namespace App\Tests\Unit\Sponsorship;

use App\Sponsorship\EndReason;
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
use App\Sponsorship\Plan;
use App\Sponsorship\SponsorshipStatus;
use App\Sponsorship\Tier;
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
            [SponsorshipStatus::Active, SponsorshipStatus::Overdue, SponsorshipStatus::Cancelled],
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

    /** @return iterable<string, array{SponsorshipStatus, object, ?SponsorshipStatus}> null where the event is not allowed */
    public static function transitions(): iterable
    {
        $start = new DateTimeImmutable('2027-01-01T00:00:00Z');
        $end = new DateTimeImmutable('2027-02-01T00:00:00Z');
        $period = new Period($start, $end);
        $plan = new Plan(Tier::BronzeCompany, Frequency::Monthly);

        $s = SponsorshipStatus::Started;
        $a = SponsorshipStatus::Active;
        $o = SponsorshipStatus::Overdue;
        $c = SponsorshipStatus::Cancelled;
        $e = SponsorshipStatus::Ended;
        $x = SponsorshipStatus::Abandoned;
        $statuses = [$s, $a, $o, $c, $e, $x];

        // after each event, by the status before it: started, active, overdue, cancelled, ended, abandoned
        $table = [
            [new StripeSubscriptionLinked('sub_1'), [$s, null, null, null, null, null]],
            [new FakturoidGeneratorLinked(1), [null, $a, $o, $c, null, null]],
            [new UpgradeInvoiced('x'), [null, $a, $o, $c, null, null]],
            [new OverdueResolved(), [null, null, $a, null, null, null]],
            [new SponsorshipActivated($period), [$a, null, null, null, null, null]],
            [new SponsorshipAbandoned(), [$x, null, null, null, null, null]],
            [new SponsorshipRenewed($period), [null, $a, $a, $c, null, null]],
            [new SponsorshipFellOverdue(null), [null, $o, $o, null, null, null]],
            [new SponsorshipChangeRequested($plan, $plan, 100_00), [null, $a, null, null, null, null]],
            [new SponsorshipChanged($plan, 100_00, $period, Initiator::Sponsor), [null, $a, $o, $c, null, null]],
            [new SponsorshipChangeFailed(), [null, $a, $o, $c, null, null]],
            [new SponsorshipChangeScheduled($plan, 100_00, $end), [null, $a, null, null, null, null]],
            [new ScheduledChangeDropped(), [null, $a, $o, null, null, null]],
            [new SponsorshipCancelled($end, Initiator::Sponsor), [null, $c, $c, null, null, null]],
            [new SponsorshipResumed($end), [null, null, null, $a, null, null]],
            [new SponsorshipEnded(EndReason::Cancelled), [null, $e, $e, $e, null, null]],
        ];
        foreach ($table as [$event, $after]) {
            foreach ($statuses as $i => $from) {
                yield sprintf('%s: %s', $from->value, $event::class) => [$from, $event, $after[$i]];
            }
        }
    }
}
