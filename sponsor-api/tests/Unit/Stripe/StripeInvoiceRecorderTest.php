<?php declare(strict_types = 1);

namespace App\Tests\Unit\Stripe;

use App\Payment\Event\PaymentAbandoned;
use App\Payment\Event\PaymentConfirmationRequested;
use App\Payment\Event\PaymentFailed;
use App\Payment\Event\PaymentProcessing;
use App\Payment\Event\PaymentRequested;
use App\Payment\Event\PaymentSucceeded;
use App\Payment\Payment;
use App\Payment\PaymentId;
use App\Payment\PaymentMethodType;
use App\Payment\PaymentPurpose;
use App\Sponsor\SponsorId;
use App\Sponsorship\Event\DebitSent;
use App\Sponsorship\Event\SponsorshipAbandoned;
use App\Sponsorship\Event\SponsorshipActivated;
use App\Sponsorship\Event\SponsorshipChanged;
use App\Sponsorship\Event\SponsorshipChangeFailed;
use App\Sponsorship\Event\SponsorshipFellOverdue;
use App\Sponsorship\Event\SponsorshipRenewed;
use App\Sponsorship\Frequency;
use App\Sponsorship\Initiator;
use App\Sponsorship\Period;
use App\Sponsorship\Sponsorship;
use App\Sponsorship\SponsorshipId;
use App\Sponsorship\Tier;
use App\Stripe\StripeCatalog;
use App\Stripe\StripeInvoice;
use App\Stripe\StripeInvoiceRecorder;
use App\Tests\TestPlan;
use App\Vat\VatTreatment;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesNamespace;
use PHPUnit\Framework\TestCase;
use Stripe\Invoice;
use Stripe\PaymentIntent;

#[CoversClass(StripeInvoiceRecorder::class)]
#[UsesNamespace('App')]
final class StripeInvoiceRecorderTest extends TestCase
{
    private const int JANUARY = 1798761600;
    private const int FEBRUARY = 1801440000;
    private const int MARCH = 1803859200;

    private const array DECLINED = ['status' => 'requires_payment_method', 'last_payment_error' => ['decline_code' => 'insufficient_funds']];

    private SponsorId $sponsorId;

    private SponsorshipId $sponsorshipId;

    protected function setUp(): void
    {
        $this->sponsorId = SponsorId::fromString('01941f29-7c00-7000-8000-000000000002');
        $this->sponsorshipId = SponsorshipId::fromString('01941f29-7c00-7000-8000-000000000001');
    }

    public function testFirstPeriodPaid(): void
    {
        $sponsorship = $this->sponsorship();
        $payment = $this->record($this->invoice(), null, $sponsorship);

        self::assertEquals([
            new PaymentRequested(
                PaymentId::fromString('in_1'),
                $this->sponsorId,
                $this->sponsorshipId,
                PaymentPurpose::FirstPeriod,
                Tier::SmallTeam,
                30_00,
                36_30,
                VatTreatment::Czech,
                self::period(self::JANUARY, self::FEBRUARY),
            ),
            new PaymentSucceeded(new DateTimeImmutable('2027-01-01T00:00:05Z'), PaymentMethodType::Card, 'ch_1'),
        ], $payment->releaseEvents());
        self::assertEquals([new SponsorshipActivated(self::period(self::JANUARY, self::FEBRUARY))], $sponsorship->releaseEvents());
    }

    public function testRepeatedWebhookRecordsNothing(): void
    {
        $sponsorship = $this->sponsorship();
        $payment = $this->record($this->invoice(), null, $sponsorship);
        $payment->releaseEvents();
        $sponsorship->releaseEvents();

        self::assertSame($payment, $this->record($this->invoice(), $payment, $sponsorship));
        self::assertSame([], $payment->releaseEvents());
        self::assertSame([], $sponsorship->releaseEvents());
    }

    public function testOneTimePaid(): void
    {
        $sponsorship = Sponsorship::startOneTime($this->sponsorshipId, $this->sponsorId, 30_00);
        $sponsorship->releaseEvents();
        $this->record($this->invoice(['billing_reason' => 'manual']), null, $sponsorship);

        self::assertEquals([new SponsorshipActivated(null)], $sponsorship->releaseEvents());
    }

    public function testRenewalFailsAndIsPaidLater(): void
    {
        $sponsorship = $this->activeSponsorship();
        $renewal = ['id' => 'in_2', 'billing_reason' => 'subscription_cycle', 'lines' => self::lines(self::FEBRUARY, self::MARCH)];
        $failed = $this->invoice($renewal + ['status' => 'open', 'next_payment_attempt' => self::FEBRUARY + 86400], self::DECLINED);
        $payment = $this->record($failed, null, $sponsorship);

        $nextAttempt = new DateTimeImmutable('2027-02-02T00:00:00Z');
        self::assertEquals(new PaymentFailed(1, 'insufficient_funds', $nextAttempt), $payment->releaseEvents()[1]);
        self::assertEquals([new SponsorshipFellOverdue($nextAttempt)], $sponsorship->releaseEvents());

        $this->record($failed, $payment, $sponsorship);
        self::assertSame([], $sponsorship->releaseEvents(), 'the same failure again');

        $this->record($this->invoice($renewal), $payment, $sponsorship);
        self::assertEquals([new SponsorshipRenewed(self::period(self::FEBRUARY, self::MARCH))], $sponsorship->releaseEvents());

        $this->record($failed, $payment, $sponsorship);
        self::assertSame([], $sponsorship->releaseEvents(), 'a failure loaded before the payment and saved after it');
    }

    public function testFailedFirstPaymentIsNotOverdue(): void
    {
        $sponsorship = $this->sponsorship();
        $payment = $this->record($this->invoice(['status' => 'open'], self::DECLINED), null, $sponsorship);

        self::assertEquals(new PaymentFailed(1, 'insufficient_funds', null), $payment->releaseEvents()[1]);
        self::assertSame([], $sponsorship->releaseEvents());
    }

    /** The error of the previous attempt stays on the payment while the bank asks for a confirmation. */
    public function testConfirmation(): void
    {
        $sponsorship = $this->sponsorship();
        $payment = $this->record(
            $this->invoice(['status' => 'open'], ['status' => 'requires_action'] + self::DECLINED),
            null,
            $sponsorship,
        );

        $events = $payment->releaseEvents();
        self::assertCount(2, $events);
        self::assertEquals(new PaymentConfirmationRequested(), $events[1]);
        self::assertSame([], $sponsorship->releaseEvents());
    }

    /** The sponsor has to come back for it, and Stripe does not try again. */
    public function testRenewalThatNeedsConfirmationIsOverdue(): void
    {
        $sponsorship = $this->activeSponsorship();
        $invoice = $this->invoice(
            ['id' => 'in_2', 'billing_reason' => 'subscription_cycle', 'lines' => self::lines(self::FEBRUARY, self::MARCH), 'status' => 'open', 'next_payment_attempt' => null],
            ['status' => 'requires_action'],
        );
        $payment = $this->record($invoice, null, $sponsorship);

        self::assertEquals([new SponsorshipFellOverdue(null)], $sponsorship->releaseEvents());
        self::assertEquals(new PaymentConfirmationRequested(), array_last($payment->releaseEvents()));

        $this->record($invoice, $payment, $sponsorship);
        self::assertSame([], $sponsorship->releaseEvents(), 'the same request again');
    }

    public function testDebitIsOnItsWay(): void
    {
        $sponsorship = $this->sponsorship();
        $sent = $this->invoice(['status' => 'open'], ['status' => 'processing']);
        $payment = $this->record($sent, null, $sponsorship);

        $events = $payment->releaseEvents();
        self::assertCount(2, $events);
        self::assertEquals(new PaymentProcessing(), $events[1]);
        self::assertEquals([new DebitSent()], $sponsorship->releaseEvents());

        $this->record($sent, $payment, $sponsorship);
        self::assertSame([[], []], [$payment->releaseEvents(), $sponsorship->releaseEvents()], 'the same debit again');
    }

    public function testOpenInvoiceIsOnlyRequested(): void
    {
        $sponsorship = $this->sponsorship();
        $payment = $this->record($this->invoice(['status' => 'open'], ['status' => 'requires_payment_method']), null, $sponsorship);

        self::assertCount(1, $payment->releaseEvents());
        self::assertSame([], $sponsorship->releaseEvents());
    }

    public function testVoidedFirstInvoiceAbandonsTheSponsorship(): void
    {
        $sponsorship = $this->sponsorship();
        $payment = $this->record($this->invoice(['status' => 'void'], self::DECLINED), null, $sponsorship);

        self::assertEquals(new PaymentAbandoned(), $payment->releaseEvents()[1]);
        self::assertEquals([new SponsorshipAbandoned()], $sponsorship->releaseEvents());
    }

    /** It can still be paid. */
    public function testWrittenOffFirstInvoiceKeepsTheSponsorship(): void
    {
        $sponsorship = $this->sponsorship();
        $payment = $this->record($this->invoice(['status' => 'uncollectible'], self::DECLINED), null, $sponsorship);

        $events = $payment->releaseEvents();
        self::assertCount(2, $events);
        self::assertEquals(new PaymentAbandoned(), $events[1]);
        self::assertSame([], $sponsorship->releaseEvents());
    }

    public function testUpgradeStartsWhenItIsPaid(): void
    {
        $sponsorship = $this->activeSponsorship();
        $bronze = TestPlan::of(Tier::BronzeCompany, Frequency::Monthly);
        $silver = TestPlan::of(Tier::SilverCompany, Frequency::Monthly);
        $now = new DateTimeImmutable('2027-01-10T00:00:00Z');
        $sponsorship->change($bronze, $now);
        $upgrade = ['id' => 'in_2', 'billing_reason' => 'subscription_update'];
        $payment = $this->record($this->invoice($upgrade + ['status' => 'open'], self::DECLINED), null, $sponsorship);
        $sponsorship->releaseEvents();

        $this->record($this->invoice($upgrade), $payment, $sponsorship);
        $period = self::period(self::JANUARY, self::FEBRUARY);
        self::assertEquals([new SponsorshipChanged($bronze, $period, Initiator::Sponsor)], $sponsorship->releaseEvents());

        $sponsorship->change($silver, $now);
        $sponsorship->releaseEvents();
        $this->record($this->invoice($upgrade), $payment, $sponsorship);
        self::assertSame([], $sponsorship->releaseEvents(), 'the paid upgrade again, while another one waits for its payment');
    }

    public function testVoidedUpgradeKeepsThePlan(): void
    {
        $sponsorship = $this->activeSponsorship();
        $bronze = TestPlan::of(Tier::BronzeCompany, Frequency::Monthly);
        $now = new DateTimeImmutable('2027-01-10T00:00:00Z');
        $sponsorship->change($bronze, $now);
        $sponsorship->releaseEvents();
        $voided = $this->invoice(['id' => 'in_2', 'billing_reason' => 'subscription_update', 'status' => 'void'], self::DECLINED);
        $payment = $this->record($voided, null, $sponsorship);
        self::assertEquals([new SponsorshipChangeFailed()], $sponsorship->releaseEvents());

        $sponsorship->change($bronze, $now);
        $sponsorship->releaseEvents();
        $this->record($voided, $payment, $sponsorship);
        self::assertSame([], $sponsorship->releaseEvents(), 'the voided upgrade again, while another one waits for its payment');
    }

    private function sponsorship(): Sponsorship
    {
        $sponsorship = Sponsorship::start($this->sponsorshipId, $this->sponsorId, TestPlan::of(Tier::SmallTeam, Frequency::Monthly));
        $sponsorship->releaseEvents();

        return $sponsorship;
    }

    private function activeSponsorship(): Sponsorship
    {
        $sponsorship = $this->sponsorship();
        $sponsorship->periodPaid(self::period(self::JANUARY, self::FEBRUARY));
        $sponsorship->releaseEvents();

        return $sponsorship;
    }

    private function record(StripeInvoice $invoice, ?Payment $payment, Sponsorship $sponsorship): Payment
    {
        return StripeInvoiceRecorder::record($invoice, $payment, $sponsorship, $sponsorship->sponsorId());
    }

    /**
     * @param array<string, mixed> $invoice
     * @param array<string, mixed> $payment
     */
    private function invoice(array $invoice = [], array $payment = []): StripeInvoice
    {
        return StripeInvoice::fromStripe(
            Invoice::constructFrom($invoice + [
                'object' => 'invoice',
                'id' => 'in_1',
                'billing_reason' => 'subscription_create',
                'status' => 'paid',
                'total' => 36_30,
                'total_excluding_tax' => 30_00,
                'attempt_count' => 1,
                'next_payment_attempt' => null,
                'metadata' => ['sponsorship_id' => $this->sponsorshipId->toString(), 'vat_treatment' => 'czech'] + StripeCatalog::METADATA,
                'parent' => null,
                'lines' => self::lines(self::JANUARY, self::FEBRUARY),
            ]),
            PaymentIntent::constructFrom($payment + [
                'object' => 'payment_intent',
                'status' => 'succeeded',
                'last_payment_error' => null,
                'latest_charge' => ['object' => 'charge', 'id' => 'ch_1', 'created' => self::JANUARY + 5, 'payment_method_details' => ['type' => 'card']],
            ]),
        );
    }

    /** @return array<string, mixed> */
    private static function lines(int $start, int $end): array
    {
        return ['object' => 'list', 'data' => [[
            'object' => 'line_item',
            'amount' => 30_00,
            'period' => ['start' => $start, 'end' => $end],
            'pricing' => ['price_details' => ['product' => 'sponsorship-small-team']],
        ]]];
    }

    private static function period(int $start, int $end): Period
    {
        return new Period(new DateTimeImmutable('@' . $start), new DateTimeImmutable('@' . $end));
    }
}
