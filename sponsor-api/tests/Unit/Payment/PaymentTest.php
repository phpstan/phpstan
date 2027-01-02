<?php declare(strict_types = 1);

namespace App\Tests\Unit\Payment;

use App\Payment\Event\DisputeLost;
use App\Payment\Event\DisputeWon;
use App\Payment\Event\PaymentAbandoned;
use App\Payment\Event\PaymentConfirmationRequested;
use App\Payment\Event\PaymentDisputed;
use App\Payment\Event\PaymentFailed;
use App\Payment\Event\PaymentProcessing;
use App\Payment\Event\PaymentRefunded;
use App\Payment\Event\PaymentRequested;
use App\Payment\Event\PaymentReverted;
use App\Payment\Event\PaymentSucceeded;
use App\Payment\Event\RefundFailed;
use App\Payment\MoneyReturned;
use App\Payment\Payment;
use App\Payment\PaymentId;
use App\Payment\PaymentMethodType;
use App\Payment\PaymentNotSucceededYet;
use App\Payment\PaymentPurpose;
use App\Sponsor\SponsorId;
use App\Sponsorship\Period;
use App\Sponsorship\SponsorshipId;
use App\Sponsorship\Tier;
use App\Vat\VatTreatment;
use DateTimeImmutable;
use LogicException;
use Patchlevel\EventSourcing\Aggregate\AggregateRoot;
use Patchlevel\EventSourcing\PhpUnit\Test\AggregateRootTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(Payment::class)]
#[CoversClass(MoneyReturned::class)]
#[CoversClass(DisputeLost::class)]
#[CoversClass(DisputeWon::class)]
#[CoversClass(PaymentDisputed::class)]
#[CoversClass(PaymentFailed::class)]
#[CoversClass(PaymentProcessing::class)]
#[CoversClass(PaymentRefunded::class)]
#[CoversClass(PaymentRequested::class)]
#[CoversClass(PaymentSucceeded::class)]
#[CoversClass(RefundFailed::class)]
#[UsesClass(Period::class)]
final class PaymentTest extends AggregateRootTestCase
{
    /** @return class-string<AggregateRoot> */
    protected function aggregateClass(): string
    {
        return Payment::class;
    }

    public function testRequest(): void
    {
        $requested = self::requested();
        $this
            ->when(static fn () => Payment::request(
                $requested->id,
                $requested->sponsorId,
                $requested->sponsorshipId,
                $requested->purpose,
                $requested->tier,
                $requested->netAmount,
                $requested->totalAmount,
                $requested->vatTreatment,
                $requested->period,
                $requested->dueOn,
            ))
            ->then($requested);
    }

    public function testConfirmationIsRequestedOncePerAttempt(): void
    {
        $this
            ->given(self::requested())
            ->when(static function (Payment $payment): void {
                self::assertTrue($payment->confirmationRequested());
                self::assertFalse($payment->confirmationRequested());
                $payment->failed(1, 'authentication_required', null);
                self::assertTrue($payment->confirmationRequested());
            })
            ->then(
                new PaymentConfirmationRequested(),
                new PaymentFailed(1, 'authentication_required', null),
                new PaymentConfirmationRequested(),
            );
    }

    public function testSepaDebitIsProcessedOnceAndSucceedsOnce(): void
    {
        $paidAt = new DateTimeImmutable('2027-01-11T00:00:00Z');
        $this
            ->given(self::requested())
            ->when(static function (Payment $payment) use ($paidAt): void {
                $payment->processing();
                $payment->processing();
                $payment->succeeded($paidAt, PaymentMethodType::SepaDebit, 'py_1');
                $payment->succeeded($paidAt, PaymentMethodType::SepaDebit, 'py_1');
            })
            ->then(new PaymentProcessing(), new PaymentSucceeded($paidAt, PaymentMethodType::SepaDebit, 'py_1'));
    }

    /** Stripe does not count the attempts that the sponsor makes in the portal. */
    public function testEachDebitFailsOnce(): void
    {
        $this
            ->given(self::requested(), new PaymentFailed(1, 'card_declined', null))
            ->when(static function (Payment $payment): void {
                $payment->processing();
                self::assertTrue($payment->failed(1, 'generic_decline', null));
                self::assertFalse($payment->failed(1, 'generic_decline', null));
                $payment->processing();
            })
            ->then(new PaymentProcessing(), new PaymentFailed(1, 'generic_decline', null), new PaymentProcessing());
    }

    public function testEachAttemptFailsOnce(): void
    {
        $nextAttempt = new DateTimeImmutable('2027-01-08T00:00:00Z');
        $this
            ->given(self::requested())
            ->when(static function (Payment $payment) use ($nextAttempt): void {
                $payment->failed(1, 'card_declined', $nextAttempt);
                $payment->failed(1, 'card_declined', $nextAttempt);
                $payment->failed(2, 'expired_card', null);
                $payment->failed(1, 'card_declined', $nextAttempt);
            })
            ->then(new PaymentFailed(1, 'card_declined', $nextAttempt), new PaymentFailed(2, 'expired_card', null));
    }

    public function testLateReportsDoNotUndoSuccess(): void
    {
        $this
            ->given(...self::succeeded())
            ->when(static function (Payment $payment): void {
                $payment->confirmationRequested();
                $payment->processing();
                $payment->failed(1, 'card_declined', null);
                $payment->abandoned();
            })
            ->then();
    }

    public function testWrittenOffInvoiceCanStillBePaid(): void
    {
        $paidAt = new DateTimeImmutable('2027-03-01T00:00:00Z');
        $this
            ->given(self::requested())
            ->when(static function (Payment $payment) use ($paidAt): void {
                $payment->abandoned();
                $payment->abandoned();
                $payment->failed(1, 'card_declined', null);
                $payment->succeeded($paidAt, PaymentMethodType::Card, 'ch_1');
            })
            ->then(new PaymentAbandoned(), new PaymentSucceeded($paidAt, PaymentMethodType::Card, 'ch_1'));
    }

    public function testTransferIsReverted(): void
    {
        $paidOn = new DateTimeImmutable('2027-01-05T00:00:00Z');
        $this
            ->given(self::requested())
            ->when(static function (Payment $payment) use ($paidOn): void {
                $payment->notPaidAfterAll();
                $payment->succeeded($paidOn, PaymentMethodType::BankTransfer, null);
                $payment->notPaidAfterAll();
                $payment->notPaidAfterAll();
                $payment->succeeded($paidOn, PaymentMethodType::BankTransfer, null);
            })
            ->then(
                new PaymentSucceeded($paidOn, PaymentMethodType::BankTransfer, null),
                new PaymentReverted(),
                new PaymentSucceeded($paidOn, PaymentMethodType::BankTransfer, null),
            );
    }

    public function testHasNoReceiptAfterItIsReverted(): void
    {
        $this
            ->given(...self::succeeded(), ...[new PaymentReverted()])
            ->when(static fn (Payment $payment) => $payment->receipt())
            ->expectsException(PaymentNotSucceededYet::class);
    }

    public function testEachRefundIsRecordedAndFailsOnce(): void
    {
        $this
            ->given(...self::succeeded())
            ->when(static function (Payment $payment): void {
                $now = new DateTimeImmutable('2027-02-01T00:00:00Z');
                self::assertSame([], $payment->returned());
                $payment->refunded('re_1', 20_00, $now);
                $payment->refunded('re_2', 101_00, $now);
                self::assertTrue($payment->refundFailed('re_1'));
                self::assertFalse($payment->refundFailed('re_1'));
                self::assertFalse($payment->refundFailed('re_3'), 'it never succeeded');
                $payment->refunded('re_1', 20_00, $now);
                self::assertEquals(['re_1' => new MoneyReturned(20_00, $now, false), 're_2' => new MoneyReturned(101_00, $now, false)], $payment->returned());
            })
            ->then(
                new PaymentRefunded('re_1', 20_00, new DateTimeImmutable('2027-02-01T00:00:00Z')),
                new PaymentRefunded('re_2', 101_00, new DateTimeImmutable('2027-02-01T00:00:00Z')),
                new RefundFailed('re_1'),
            );
    }

    public function testRefundWaitsForThePayment(): void
    {
        $this
            ->given(self::requested())
            ->when(static fn (Payment $payment) => $payment->refunded('re_1', 20_00, new DateTimeImmutable('2027-02-01T00:00:00Z')))
            ->expectsException(PaymentNotSucceededYet::class);
    }

    public function testEachDisputeHasOneResult(): void
    {
        $this
            ->given(...self::succeeded())
            ->when(static function (Payment $payment): void {
                $now = new DateTimeImmutable('2027-02-01T00:00:00Z');
                $payment->disputed('dp_1', 121_00, 'fraudulent');
                $payment->disputed('dp_1', 121_00, 'fraudulent');
                $payment->disputeWon('dp_1');
                $payment->disputeLost('dp_1', 121_00, $now);
                self::assertSame([], $payment->returned());
                $payment->disputed('dp_2', 50_00, 'debit_not_authorized');
                // the bank may take back less than it asked for
                $payment->disputeLost('dp_2', 40_00, $now);
                $payment->disputeWon('dp_2');
                $payment->disputed('dp_2', 50_00, 'debit_not_authorized');
                self::assertEquals(['dp_2' => new MoneyReturned(40_00, $now, true)], $payment->returned());
            })
            ->then(
                new PaymentDisputed('dp_1', 121_00, 'fraudulent'),
                new DisputeWon('dp_1'),
                new PaymentDisputed('dp_2', 50_00, 'debit_not_authorized'),
                new DisputeLost('dp_2', 40_00, new DateTimeImmutable('2027-02-01T00:00:00Z')),
            );
    }

    public function testDisputeWaitsForThePayment(): void
    {
        $this
            ->given(self::requested())
            ->when(static fn (Payment $payment) => $payment->disputed('dp_1', 121_00, 'fraudulent'))
            ->expectsException(PaymentNotSucceededYet::class);
    }

    public function testResultOfUnknownDispute(): void
    {
        $this
            ->given(...self::succeeded())
            ->when(static fn (Payment $payment) => $payment->disputeLost('dp_1', 121_00, new DateTimeImmutable('2027-02-01T00:00:00Z')))
            ->expectsException(LogicException::class);
    }

    /** @return list<object> */
    private static function succeeded(): array
    {
        return [self::requested(), new PaymentSucceeded(new DateTimeImmutable('2027-01-01T00:00:00Z'), PaymentMethodType::Card, 'ch_1')];
    }

    public function testKnowsWhatTheInvoiceNeeds(): void
    {
        $requested = self::requested();
        $succeeded = new PaymentSucceeded(new DateTimeImmutable('2027-01-01T00:00:05Z'), PaymentMethodType::Card, 'ch_1');
        $this
            ->given($requested, $succeeded)
            ->when(static function (Payment $payment) use ($requested, $succeeded): void {
                self::assertEquals($requested, $payment->details());
                self::assertEquals($succeeded, $payment->receipt());
                self::assertTrue($payment->isSucceeded());
            })
            ->then();
    }

    public function testHasNoReceiptBeforeItSucceeds(): void
    {
        $this
            ->given(self::requested())
            ->when(static fn (Payment $payment) => $payment->receipt())
            ->expectsException(PaymentNotSucceededYet::class);
    }

    private static function requested(): PaymentRequested
    {
        return new PaymentRequested(
            PaymentId::fromString('in_1'),
            SponsorId::fromString('01941f29-7c00-7000-8000-000000000002'),
            SponsorshipId::fromString('01941f29-7c00-7000-8000-000000000001'),
            PaymentPurpose::FirstPeriod,
            Tier::BronzeCompany,
            100_00,
            121_00,
            VatTreatment::Czech,
            new Period(new DateTimeImmutable('2027-01-01T00:00:00Z'), new DateTimeImmutable('2027-02-01T00:00:00Z')),
            '2027-01-15',
        );
    }
}
