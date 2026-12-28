<?php declare(strict_types = 1);

namespace App\Tests\Unit\Stripe;

use App\Email\SendDebitEmail;
use App\Email\SendPaymentFailedEmail;
use App\Invoicing\IssueInvoice;
use App\Payment\GiveUpDebit;
use App\Payment\PaymentMethodType;
use App\Payment\PaymentPurpose;
use App\Sponsorship\Period;
use App\Sponsorship\Tier;
use App\Stripe\StripeCatalog;
use App\Stripe\StripeInvoice;
use App\Stripe\StripeInvoiceStatus;
use App\Vat\Price;
use App\Vat\VatTreatment;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Stripe\Invoice;
use Stripe\PaymentIntent;
use UnexpectedValueException;
use ValueError;

/** The arrays are cut from what the sandbox returned. */
#[CoversClass(StripeInvoice::class)]
#[CoversClass(GiveUpDebit::class)]
#[CoversClass(IssueInvoice::class)]
#[CoversClass(SendDebitEmail::class)]
#[CoversClass(SendPaymentFailedEmail::class)]
#[UsesClass(StripeCatalog::class)]
#[UsesClass(Price::class)]
#[UsesClass(VatTreatment::class)]
#[UsesClass(Period::class)]
#[UsesClass(Tier::class)]
final class StripeInvoiceTest extends TestCase
{
    private const string SPONSORSHIP = '01a2bc0b-40b2-72a3-b9ca-f5aaa95630cb';

    public function testPaidFirstPeriod(): void
    {
        $invoice = StripeInvoice::fromStripe(self::invoice(), self::payment());

        self::assertSame('in_1', $invoice->id->toString());
        self::assertSame(self::SPONSORSHIP, $invoice->sponsorshipId->toString());
        self::assertSame(PaymentPurpose::FirstPeriod, $invoice->purpose);
        self::assertSame(Tier::SmallTeam, $invoice->tier);
        self::assertSame([30_00, 36_30], [$invoice->netAmount, $invoice->totalAmount]);
        self::assertSame(VatTreatment::Czech, $invoice->vatTreatment);
        self::assertEquals(new Period(new DateTimeImmutable('2026-12-28T09:46:24Z'), new DateTimeImmutable('2027-01-28T09:46:24Z')), $invoice->period);
        self::assertSame(StripeInvoiceStatus::Paid, $invoice->status);
        self::assertSame(1, $invoice->attempt);
        self::assertNull($invoice->nextAttempt);
        self::assertNull($invoice->failure);
        self::assertFalse($invoice->needsConfirmation);
        self::assertEquals(new DateTimeImmutable('2026-12-28T09:46:28Z'), $invoice->paidAt);
        self::assertSame(PaymentMethodType::Card, $invoice->paidBy);
        self::assertSame('ch_1', $invoice->chargeId);
        self::assertEquals(new IssueInvoice('in_1'), $invoice->nextMessage());
    }

    public function testPaidOneTimeWithoutVat(): void
    {
        $invoice = StripeInvoice::fromStripe(
            self::invoice([
                'billing_reason' => 'manual',
                'total' => 123_00,
                'total_excluding_tax' => 123_00,
                'parent' => null,
                'metadata' => self::metadata(VatTreatment::OutsideEuropeanUnion),
                'lines' => ['object' => 'list', 'data' => [self::line('sponsorship-one-time')]],
            ]),
            self::payment(),
        );

        self::assertSame(self::SPONSORSHIP, $invoice->sponsorshipId->toString());
        self::assertSame(PaymentPurpose::OneTime, $invoice->purpose);
        self::assertNull($invoice->tier);
        self::assertSame([123_00, 123_00], [$invoice->netAmount, $invoice->totalAmount]);
        self::assertNull($invoice->period);
    }

    /** The debit was sent nine days before it arrived. */
    public function testPaidByDebit(): void
    {
        $invoice = StripeInvoice::fromStripe(self::invoice(['status_transitions' => ['paid_at' => 1799228788]]), self::debit('succeeded'));

        self::assertEquals(new DateTimeImmutable('2027-01-06T09:46:28Z'), $invoice->paidAt);
        self::assertSame(PaymentMethodType::SepaDebit, $invoice->paidBy);
        self::assertSame('py_1', $invoice->chargeId);
        self::assertFalse($invoice->isDebitSent);
        self::assertEquals(new IssueInvoice('in_1'), $invoice->nextMessage());
    }

    #[DataProvider('debits')]
    public function testDebit(string $billingReason, string $status, bool $isSent, ?object $nextMessage): void
    {
        $invoice = StripeInvoice::fromStripe(self::invoice(['billing_reason' => $billingReason, 'status' => 'open']), self::debit($status));

        self::assertSame($isSent, $invoice->isDebitSent);
        self::assertNull($invoice->paidAt);
        self::assertEquals($nextMessage, $invoice->nextMessage());
    }

    /** @return iterable<string, array{string, string, bool, ?object}> */
    public static function debits(): iterable
    {
        yield 'first sent' => ['subscription_create', 'processing', true, new SendDebitEmail('in_1')];
        yield 'first failed' => ['subscription_create', 'requires_payment_method', false, new GiveUpDebit('in_1', 'py_1')];
        yield 'upgrade sent' => ['subscription_update', 'processing', true, null];
        yield 'upgrade failed' => ['subscription_update', 'requires_payment_method', false, new GiveUpDebit('in_1', 'py_1')];
        yield 'renewal sent' => ['subscription_cycle', 'processing', true, null];
        yield 'renewal failed' => ['subscription_cycle', 'requires_payment_method', false, new SendPaymentFailedEmail('in_1', 'py_1')];
    }

    public function testVoidedAfterAFailedDebit(): void
    {
        self::assertNull(StripeInvoice::fromStripe(self::invoice(['status' => 'void']), self::debit('requires_payment_method'))->nextMessage());
    }

    /** The visitor tries another card in the form. */
    public function testFirstCardDeclined(): void
    {
        $invoice = StripeInvoice::fromStripe(self::invoice(['status' => 'open']), self::payment([
            'status' => 'requires_payment_method',
            'last_payment_error' => ['code' => 'card_declined'],
        ]));

        self::assertNull($invoice->nextMessage());
    }

    public function testRenewalWaitsForItsFirstAttempt(): void
    {
        $invoice = StripeInvoice::fromStripe(self::invoice(['billing_reason' => 'subscription_cycle', 'status' => 'open']), self::payment(['status' => 'requires_payment_method', 'latest_charge' => null]));

        self::assertNull($invoice->nextMessage());
    }

    /** Small Team to Bronze in the middle of January. */
    public function testPaidUpgrade(): void
    {
        $period = ['start' => 1800057600, 'end' => 1801483200];
        $invoice = StripeInvoice::fromStripe(
            self::invoice([
                'billing_reason' => 'subscription_update',
                'total' => 45_08,
                'total_excluding_tax' => 37_26,
                'lines' => ['object' => 'list', 'data' => [
                    ['amount' => -15_97, 'period' => $period] + self::line('sponsorship-small-team'),
                    ['amount' => 53_23, 'period' => $period] + self::line('sponsorship-bronze-company'),
                ]],
            ]),
            self::payment(),
        );

        self::assertSame(PaymentPurpose::Change, $invoice->purpose);
        self::assertSame(Tier::BronzeCompany, $invoice->tier);
        self::assertSame([37_26, 45_08], [$invoice->netAmount, $invoice->totalAmount]);
        self::assertEquals(new Period(new DateTimeImmutable('2027-01-16T00:00:00Z'), new DateTimeImmutable('2027-02-01T12:00:00Z')), $invoice->period);
    }

    /** We made two changes in the Dashboard, which Stripe charges with the renewal. */
    public function testRenewalWithEarlierChanges(): void
    {
        $january = ['start' => 1800057600, 'end' => 1801483200];
        $invoice = StripeInvoice::fromStripe(
            self::invoice(['billing_reason' => 'subscription_cycle', 'lines' => ['object' => 'list', 'data' => [
                ['amount' => -30_00, 'period' => $january] + self::line('sponsorship-small-team'),
                ['amount' => 100_00, 'period' => $january] + self::line('sponsorship-bronze-company'),
                ['period' => ['start' => 1801483200, 'end' => 1803902400]] + self::line('sponsorship-silver-company'),
                ['amount' => 60_00, 'period' => $january] + self::line('sponsorship-small-team'),
            ]]]),
            self::payment(),
        );

        self::assertSame(Tier::SilverCompany, $invoice->tier);
        self::assertEquals(new Period(new DateTimeImmutable('2027-02-01T12:00:00Z'), new DateTimeImmutable('2027-03-01T12:00:00Z')), $invoice->period);
    }

    public function testLastOfMoreChangesIsTheFirstLine(): void
    {
        $invoice = StripeInvoice::fromStripe(
            self::invoice(['billing_reason' => 'subscription_update', 'lines' => ['object' => 'list', 'data' => [self::line('sponsorship-silver-company'), self::line('sponsorship-bronze-company')]]]),
            self::payment(),
        );

        self::assertSame(Tier::SilverCompany, $invoice->tier);
    }

    public function testPaidOutsideStripe(): void
    {
        $invoice = StripeInvoice::fromStripe(self::invoice(['status_transitions' => ['paid_at' => 1798451188]]), null);

        self::assertEquals(new DateTimeImmutable('2026-12-28T09:46:28Z'), $invoice->paidAt);
        self::assertSame(PaymentMethodType::BankTransfer, $invoice->paidBy);
        self::assertNull($invoice->chargeId);
        self::assertEquals(new IssueInvoice('in_1'), $invoice->nextMessage());
    }

    /** @param array<string, string> $error */
    #[DataProvider('errors')]
    public function testFailedRenewal(array $error, string $failure): void
    {
        $invoice = StripeInvoice::fromStripe(
            self::invoice(['billing_reason' => 'subscription_cycle', 'status' => 'open', 'attempt_count' => 2, 'next_payment_attempt' => 1798624800]),
            self::payment(['status' => 'requires_payment_method', 'last_payment_error' => $error]),
        );

        self::assertSame(PaymentPurpose::Renewal, $invoice->purpose);
        self::assertSame(StripeInvoiceStatus::Open, $invoice->status);
        self::assertSame(2, $invoice->attempt);
        self::assertEquals(new DateTimeImmutable('2026-12-30T10:00:00Z'), $invoice->nextAttempt);
        self::assertSame($failure, $invoice->failure);
        self::assertFalse($invoice->needsConfirmation);
        self::assertNull($invoice->paidAt);
        self::assertNull($invoice->paidBy);
        self::assertNull($invoice->chargeId, 'the charge of the failed attempt');
        self::assertEquals(new SendPaymentFailedEmail('in_1', null), $invoice->nextMessage());
    }

    /** @return iterable<array{array<string, string>, string}> */
    public static function errors(): iterable
    {
        yield [['type' => 'card_error', 'code' => 'card_declined', 'decline_code' => 'insufficient_funds'], 'insufficient_funds'];
        yield [['type' => 'card_error', 'code' => 'expired_card'], 'expired_card'];
        yield [['type' => 'api_error'], 'unknown'];
    }

    public function testWaitsForConfirmation(): void
    {
        $invoice = StripeInvoice::fromStripe(self::invoice(['status' => 'open', 'attempt_count' => 0]), self::payment(['status' => 'requires_action']));

        self::assertTrue($invoice->needsConfirmation);
        self::assertSame(1, $invoice->attempt);
        self::assertNull($invoice->nextMessage(), 'the visitor confirms it in the form');
    }

    /** @param ?string $charge the ID of the last one that failed */
    #[TestWith([null])]
    #[TestWith(['py_1'])]
    public function testRenewalWaitsForConfirmation(?string $charge): void
    {
        $invoice = StripeInvoice::fromStripe(
            self::invoice(['billing_reason' => 'subscription_cycle', 'status' => 'open', 'attempt_count' => 0]),
            $charge === null ? self::payment(['status' => 'requires_action', 'latest_charge' => null]) : self::debit('requires_action'),
        );

        // the one about a failed debit has been sent already
        self::assertEquals(new SendPaymentFailedEmail('in_1', $charge, true), $invoice->nextMessage());
    }

    public function testFinalizedWithoutPayment(): void
    {
        $invoice = StripeInvoice::fromStripe(self::invoice(['status' => 'open']), null);

        self::assertNull($invoice->failure);
        self::assertFalse($invoice->needsConfirmation);
        self::assertNull($invoice->paidAt);
    }

    /** @param array<string, mixed> $change */
    #[DataProvider('unexpected')]
    public function testRefusesWhatItDoesNotUnderstand(array $change, ?PaymentIntent $payment, string $message): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessageIsOrContains($message);

        StripeInvoice::fromStripe(self::invoice($change), $payment);
    }

    /** @return iterable<array{array<string, mixed>, ?PaymentIntent, string}> */
    public static function unexpected(): iterable
    {
        yield [['billing_reason' => 'subscription_threshold'], self::payment(), 'Invoice in_1 was created for subscription_threshold.'];
        yield [['billing_reason' => null], self::payment(), 'Invoice in_1 was created for no reason.'];
        yield [['total' => 30_00], self::payment(), 'The VAT on invoice in_1 is not 21 %.'];
        yield 'from the credit of the customer' => [['amount_paid' => 0], null, 'Invoice in_1 was paid without a charge.'];
        yield 'charge missing' => [[], self::payment(['latest_charge' => null]), 'Invoice in_1 was paid without a charge.'];
        yield [
            [],
            self::payment(['latest_charge' => ['object' => 'charge', 'id' => 'ch_1', 'created' => 1, 'payment_method_details' => ['type' => 'klarna']]]),
            'Invoice in_1 was paid by an unknown method.',
        ];
        yield [['lines' => ['object' => 'list', 'data' => []]], self::payment(), 'Invoice in_1 charges nothing.'];
        yield [['lines' => ['object' => 'list', 'data' => [['amount' => 0] + self::line('sponsorship-small-team')]]], self::payment(), 'Invoice in_1 charges nothing.'];
        yield [['lines' => ['object' => 'list', 'data' => [['pricing' => null] + self::line('')]]], self::payment(), 'Line il_1 has no product.'];
    }

    public function testRefusesUnknownVatTreatment(): void
    {
        $this->expectException(ValueError::class);

        StripeInvoice::fromStripe(self::invoice(['parent' => null, 'metadata' => StripeCatalog::METADATA]), self::payment());
    }

    /** @param array<string, mixed> $change */
    private static function invoice(array $change = []): Invoice
    {
        return Invoice::constructFrom($change + [
            'object' => 'invoice',
            'id' => 'in_1',
            'billing_reason' => 'subscription_create',
            'status' => 'paid',
            'total' => 36_30,
            'total_excluding_tax' => 30_00,
            'amount_paid' => 36_30,
            'attempt_count' => 1,
            'next_payment_attempt' => null,
            'status_transitions' => ['paid_at' => null],
            'metadata' => [],
            'parent' => ['type' => 'subscription_details', 'subscription_details' => ['metadata' => self::metadata(VatTreatment::Czech), 'subscription' => 'sub_1']],
            'lines' => ['object' => 'list', 'data' => [self::line('sponsorship-small-team')]],
        ]);
    }

    /** @param array<string, mixed> $change */
    private static function payment(array $change = []): PaymentIntent
    {
        return PaymentIntent::constructFrom($change + [
            'object' => 'payment_intent',
            'id' => 'pi_1',
            'status' => 'succeeded',
            'last_payment_error' => null,
            'latest_charge' => ['object' => 'charge', 'id' => 'ch_1', 'created' => 1798451188, 'payment_method_details' => ['type' => 'card']],
        ]);
    }

    private static function debit(string $status): PaymentIntent
    {
        return self::payment([
            'status' => $status,
            'last_payment_error' => $status === 'requires_payment_method' ? ['code' => 'payment_intent_payment_attempt_failed'] : null,
            'latest_charge' => ['object' => 'charge', 'id' => 'py_1', 'created' => 1798451188, 'payment_method_details' => ['type' => 'sepa_debit']],
        ]);
    }

    /** @return array<string, mixed> */
    private static function line(string $product): array
    {
        return [
            'object' => 'line_item',
            'id' => 'il_1',
            'amount' => 30_00,
            'period' => ['start' => 1798451184, 'end' => 1801129584],
            'pricing' => ['type' => 'price_details', 'price_details' => ['product' => $product]],
        ];
    }

    /** @return array<string, string> */
    private static function metadata(VatTreatment $treatment): array
    {
        return StripeCatalog::METADATA + ['sponsorship_id' => self::SPONSORSHIP, 'vat_treatment' => $treatment->value];
    }
}
