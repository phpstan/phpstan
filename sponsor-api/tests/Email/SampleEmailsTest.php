<?php declare(strict_types = 1);

namespace App\Tests\Email;

use App\Email\ConfirmationEmail;
use App\Email\CreditNoteEmail;
use App\Email\DebitEmail;
use App\Email\EndingEmail;
use App\Email\NewAddressEmail;
use App\Email\OldAddressEmail;
use App\Email\PaymentEmail;
use App\Email\PaymentFailedEmail;
use App\Email\PaymentMethodEmail;
use App\Email\RenewalEmail;
use App\Email\ScheduledChangeEmail;
use App\Email\SendTransferEmail;
use App\Email\SignInEmail;
use App\Email\TransferEmail;
use App\Email\TransferNotice;
use App\Email\VatNoticeEmail;
use App\Invoicing\Event\CreditNoteIssued;
use App\Payment\Debit;
use App\Payment\Event\PaymentRequested;
use App\Payment\PaymentId;
use App\Payment\PaymentPurpose;
use App\Sponsor\BillingDetails;
use App\Sponsor\PaymentMethod;
use App\Sponsor\SponsorId;
use App\Sponsorship\Ending;
use App\Sponsorship\EndReason;
use App\Sponsorship\Frequency;
use App\Sponsorship\Period;
use App\Sponsorship\Plan;
use App\Sponsorship\RenewalNotice;
use App\Sponsorship\ScheduledChange;
use App\Sponsorship\SponsorshipId;
use App\Sponsorship\Tier;
use App\Vat\Price;
use App\Vat\VatTreatment;
use App\Vat\ViesAnswer;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Email;

/** Sends every email to MAILER_DSN. The screenshots in emails/visual-tests are taken of what Mailpit received, found by the recipient. */
#[CoversNothing]
final class SampleEmailsTest extends KernelTestCase
{
    #[DataProvider('emails')]
    public function testSend(Email $email): void
    {
        $sent = self::getContainer()->get(TransportInterface::class)->send($email);

        self::assertNotNull($sent);
        self::assertStringNotContainsString('{{', $sent->toString());
    }

    /** @return iterable<string, array{Email}> */
    public static function emails(): iterable
    {
        yield 'confirmation' => [ConfirmationEmail::create('confirmation@example.com', '482913')];
        yield 'sign-in' => [SignInEmail::create('sign-in@example.com', 'https://phpstan.org/sponsor/manage#token', false)];
        yield 'sign-in-from-form' => [SignInEmail::create('sign-in-from-form@example.com', 'https://phpstan.org/sponsor/manage#token', true)];
        yield 'new-address' => [NewAddressEmail::create('new-address@example.com', 'https://phpstan.org/sponsor/manage#email=token')];
        yield 'old-address' => [OldAddressEmail::create(self::billing('old-address'))];
        yield 'payment' => [self::payment('payment', PaymentPurpose::FirstPeriod, Tier::GoldCompany, 7260_00)];
        yield 'payment-renewal' => [self::payment('payment-renewal', PaymentPurpose::Renewal, Tier::SmallTeam, 36_30)];
        yield 'payment-change' => [self::payment('payment-change', PaymentPurpose::Change, Tier::BronzeCompany, 45_08)];
        yield 'payment-one-time' => [self::payment('payment-one-time', PaymentPurpose::OneTime, null, 60_50)];
        yield 'cancelled' => [self::ending('cancelled', null)];
        yield 'ended' => [self::ending('ended', EndReason::Cancelled)];
        yield 'ended-unpaid' => [self::ending('ended-unpaid', EndReason::NotPaid)];
        yield 'ended-disputed' => [self::ending('ended-disputed', EndReason::DisputeLost)];
        yield 'debit' => [DebitEmail::create(self::billing('debit'), self::requested(PaymentPurpose::FirstPeriod, Tier::SmallTeam, 435_60), new Debit('3000', 'NXDSYREGC9PSMKWY'))];
        foreach ([PaymentPurpose::FirstPeriod, PaymentPurpose::Renewal, PaymentPurpose::Change] as $purpose) {
            $name = 'payment-failed-' . $purpose->value;

            yield $name => [PaymentFailedEmail::create(self::billing($name), self::requested($purpose, Tier::SmallTeam, 435_60), false)];
        }

        yield 'payment-confirmation' => [PaymentFailedEmail::create(self::billing('payment-confirmation'), self::requested(PaymentPurpose::Renewal, Tier::SmallTeam, 435_60), true)];
        yield 'renewal' => [self::renewal('renewal', RenewalNotice::Renews)];
        yield 'card-expires' => [self::renewal('card-expires', RenewalNotice::CardExpires)];
        yield 'scheduled-change' => [ScheduledChangeEmail::create(
            self::billing('scheduled-change'),
            new ScheduledChange(new Plan(Tier::SmallTeam, Frequency::Monthly, 30_00), new DateTimeImmutable('2028-01-01T00:00:00Z'), 1),
            VatTreatment::EuropeanUnion,
        )];
        yield 'payment-method' => [PaymentMethodEmail::create(self::billing('payment-method'), PaymentMethod::card('pm_1', 'mastercard', '4444', 12, 2030))];

        yield 'credit-note' => [self::creditNote('credit-note', false)];
        yield 'credit-note-dispute' => [self::creditNote('credit-note-dispute', true)];
        yield 'transfer' => [self::transfer('transfer', TransferNotice::Issued)];
        yield 'transfer-overdue' => [self::transfer('transfer-overdue', TransferNotice::Overdue)];
        yield 'vat-notice' => [self::vatNotice('vat-notice', ViesAnswer::NotRegistered)];
        yield 'vat-notice-unanswered' => [self::vatNotice('vat-notice-unanswered', ViesAnswer::Unavailable)];
    }

    private static function renewal(string $name, RenewalNotice $notice): TemplatedEmail
    {
        return RenewalEmail::create(
            self::billing($name),
            $notice,
            new Plan(Tier::SmallTeam, Frequency::Annual, 360_00),
            Price::of(360_00, VatTreatment::EuropeanUnion),
            PaymentMethod::card('pm_1', 'visa', '4242', 12, $notice === RenewalNotice::CardExpires ? 2027 : 2030),
            new DateTimeImmutable('2028-01-01T00:00:00Z'),
        );
    }

    private static function vatNotice(string $name, ViesAnswer $vies): TemplatedEmail
    {
        return VatNoticeEmail::create(
            new BillingDetails('Beispiel & Söhne GmbH', $name . '@example.com', 'Hauptstraße 1', 'Berlin', '10115', 'DE', 'DE123456789'),
            Price::of(30_00, VatTreatment::EuropeanUnion),
            new DateTimeImmutable('2027-02-01T12:00:00Z'),
            $vies,
        );
    }

    private static function ending(string $name, ?EndReason $reason): TemplatedEmail
    {
        return EndingEmail::create(self::billing($name), new Ending(Tier::BronzeCompany, new DateTimeImmutable('2028-01-01T00:00:00Z'), $reason, 1));
    }

    private static function transfer(string $name, TransferNotice $notice): Email
    {
        return TransferEmail::create(
            self::billing($name),
            self::requested(PaymentPurpose::FirstPeriod, Tier::BronzeCompany, 1452_00),
            new SendTransferEmail($notice, 'fakturoid-1', '1-2027-0001', '', '2027-01-15', 'CZ65 0800 0000 1920 0014 5399', 'GIBACZPX', '20270001', ''),
            '%PDF-',
        );
    }

    private static function creditNote(string $name, bool $isDispute): TemplatedEmail
    {
        $payment = self::requested(PaymentPurpose::FirstPeriod, Tier::SmallTeam, 435_60);

        return CreditNoteEmail::create(
            self::billing($name),
            $payment,
            '2027-0001',
            new CreditNoteIssued($payment->sponsorId, 're_1', 2, '2027-0002', 435_60, '2027-02-01', ''),
            $isDispute,
            '%PDF-',
        );
    }

    private static function payment(string $name, PaymentPurpose $purpose, ?Tier $tier, int $total): TemplatedEmail
    {
        return PaymentEmail::create(self::billing($name), self::requested($purpose, $tier, $total), '2027-0001', '%PDF-');
    }

    private static function billing(string $name): BillingDetails
    {
        return new BillingDetails('Beispiel & Söhne GmbH', $name . '@example.com', 'Hauptstraße 1', 'Berlin', '10115', 'DE', null);
    }

    private static function requested(PaymentPurpose $purpose, ?Tier $tier, int $total): PaymentRequested
    {
        return new PaymentRequested(
            PaymentId::fromString('in_1'),
            SponsorId::generate(),
            SponsorshipId::generate(),
            $purpose,
            $tier,
            $total,
            $total,
            VatTreatment::EuropeanUnion,
            $tier === null ? null : new Period(new DateTimeImmutable('2027-01-01T00:00:00Z'), new DateTimeImmutable('2028-01-01T00:00:00Z')),
        );
    }
}
