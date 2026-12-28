<?php declare(strict_types = 1);

namespace App\Tests\Unit\Stripe;

use App\Email\SendDisputeEmail;
use App\Payment\Event\DisputeLost;
use App\Payment\Event\DisputeWon;
use App\Payment\Event\PaymentDisputed;
use App\Payment\Event\PaymentRefunded;
use App\Payment\Event\RefundFailed;
use App\Payment\Payment;
use App\Payment\PaymentId;
use App\Payment\PaymentMethodType;
use App\Payment\PaymentPurpose;
use App\Sponsor\SponsorId;
use App\Sponsorship\EndReason;
use App\Sponsorship\Event\SponsorshipEnded;
use App\Sponsorship\Sponsorship;
use App\Sponsorship\SponsorshipId;
use App\Stripe\StripeReturnRecorder;
use App\Vat\VatTreatment;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\Attributes\UsesNamespace;
use PHPUnit\Framework\TestCase;
use Stripe\Dispute;
use Stripe\Refund;

#[CoversClass(StripeReturnRecorder::class)]
#[UsesNamespace('App')]
final class StripeReturnRecorderTest extends TestCase
{
    private DateTimeImmutable $now;

    private Payment $payment;

    private Sponsorship $sponsorship;

    protected function setUp(): void
    {
        $this->now = new DateTimeImmutable('2027-02-01T00:00:00Z');
        $sponsorId = SponsorId::generate();
        $id = SponsorshipId::generate();
        $this->sponsorship = Sponsorship::startOneTime($id, $sponsorId, 100_00);
        $this->sponsorship->oneTimePaymentArrived();
        $this->sponsorship->releaseEvents();
        $this->payment = Payment::request(PaymentId::fromString('in_1'), $sponsorId, $id, PaymentPurpose::OneTime, null, 100_00, 121_00, VatTreatment::Czech, null);
        $this->payment->succeeded(new DateTimeImmutable('2027-01-01T00:00:00Z'), PaymentMethodType::Card, 'ch_1');
        $this->payment->releaseEvents();
    }

    public function testRefundKeepsTheSponsorshipRunning(): void
    {
        $refunds = [self::refund('re_1', 'succeeded', 20_00), self::refund('re_2', 'pending', 30_00), self::refund('re_3', 'failed', 40_00), self::refund('re_4', 'succeeded', 50_00)];
        self::assertSame([], $this->record($refunds, []));
        self::assertSame([], $this->record($refunds, []));

        self::assertEquals([new PaymentRefunded('re_1', 20_00, $this->now), new PaymentRefunded('re_4', 50_00, $this->now)], $this->payment->releaseEvents());
        self::assertSame([], $this->sponsorship->releaseEvents());
    }

    public function testRefundThatFailedLaterIsReportedOnce(): void
    {
        $this->record([self::refund('re_1', 'succeeded', 20_00), self::refund('re_2', 'succeeded', 30_00)], []);
        $this->payment->releaseEvents();

        $failed = [self::refund('re_1', 'failed', 20_00), self::refund('re_2', 'failed', 30_00)];
        self::assertSame(['re_1', 're_2'], $this->record($failed, []));
        self::assertSame([], $this->record($failed, []));
        self::assertEquals([new RefundFailed('re_1'), new RefundFailed('re_2')], $this->payment->releaseEvents());
    }

    public function testLostDisputeEndsTheSponsorship(): void
    {
        $this->record([], [self::dispute('needs_response')]);
        self::assertEquals([new PaymentDisputed('dp_1', 121_00, 'fraudulent')], $this->payment->releaseEvents());
        self::assertSame([], $this->sponsorship->releaseEvents());

        $this->record([], [self::dispute('lost')]);
        self::assertEquals([new DisputeLost('dp_1', 121_00, $this->now)], $this->payment->releaseEvents());
        self::assertEquals([new SponsorshipEnded(EndReason::DisputeLost)], $this->sponsorship->releaseEvents());
    }

    #[TestWith(['won'])]
    #[TestWith(['warning_closed'])]
    public function testWonDispute(string $status): void
    {
        $this->record([], [self::dispute($status)]);

        self::assertEquals([new PaymentDisputed('dp_1', 121_00, 'fraudulent'), new DisputeWon('dp_1')], $this->payment->releaseEvents());
        self::assertSame([], $this->sponsorship->releaseEvents());
    }

    public function testTellsUsWhichDisputesToAnswer(): void
    {
        $disputes = array_map(self::dispute(...), ['lost', 'needs_response', 'under_review', 'warning_needs_response', 'won']);
        $email = new SendDisputeEmail('dp_1', 'in_1', 'pi_1', 121_00, 'fraudulent', 1799228788);

        self::assertEquals([$email, $email], StripeReturnRecorder::toAnswer($disputes, 'in_1', 'pi_1'));
    }

    /**
     * @param list<Refund> $refunds
     * @param list<Dispute> $disputes
     * @return list<string>
     */
    private function record(array $refunds, array $disputes): array
    {
        return StripeReturnRecorder::record($refunds, $disputes, $this->payment, $this->sponsorship, $this->now);
    }

    private static function refund(string $id, string $status, int $amount): Refund
    {
        return Refund::constructFrom(['id' => $id, 'object' => 'refund', 'status' => $status, 'amount' => $amount]);
    }

    private static function dispute(string $status): Dispute
    {
        return Dispute::constructFrom(['id' => 'dp_1', 'object' => 'dispute', 'status' => $status, 'amount' => 121_00, 'reason' => 'fraudulent', 'evidence_details' => ['due_by' => 1799228788]]);
    }
}
