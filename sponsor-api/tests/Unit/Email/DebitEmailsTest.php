<?php declare(strict_types = 1);

namespace App\Tests\Unit\Email;

use App\Email\DebitEmail;
use App\Email\PaymentFailedEmail;
use App\Payment\Debit;
use App\Payment\Event\PaymentRequested;
use App\Payment\PaymentId;
use App\Payment\PaymentPurpose;
use App\Sponsor\BillingDetails;
use App\Sponsor\SponsorId;
use App\Sponsorship\Period;
use App\Sponsorship\SponsorshipId;
use App\Sponsorship\Tier;
use App\Vat\VatTreatment;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\Attributes\UsesNamespace;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mime\Address;

#[CoversClass(DebitEmail::class)]
#[CoversClass(PaymentFailedEmail::class)]
#[CoversClass(Debit::class)]
#[UsesNamespace('App')]
final class DebitEmailsTest extends TestCase
{
    private const array ROWS = ['Sponsorship' => 'Small Team', 'Period' => 'January 1st, 2027 - January 1st, 2028', 'To pay' => '€435.60'];

    public function testDebit(): void
    {
        $email = DebitEmail::create(self::billing(), self::payment(PaymentPurpose::FirstPeriod), new Debit('3000', 'NXDSYREGC9PSMKWY'));

        self::assertEnvelope($email, 'Your payment to PHPStan is on its way', 'debit');
        self::assertSame(
            ['title' => 'Your payment to PHPStan is on its way', 'rows' => self::ROWS + ['IBAN' => 'ending 3000', 'Mandate reference' => 'NXDSYREGC9PSMKWY']],
            $email->getContext(),
        );
    }

    #[TestWith([PaymentPurpose::FirstPeriod, false, false])]
    #[TestWith([PaymentPurpose::Renewal, true, false])]
    #[TestWith([PaymentPurpose::Change, false, true])]
    public function testPaymentFailed(PaymentPurpose $purpose, bool $isRenewal, bool $isChange): void
    {
        $email = PaymentFailedEmail::create(self::billing(), self::payment($purpose), false);

        self::assertEnvelope($email, 'Your payment to PHPStan failed', 'payment-failed');
        self::assertSame(
            ['title' => 'Your payment to PHPStan failed', 'needs_confirmation' => false, 'is_renewal' => $isRenewal, 'is_change' => $isChange, 'rows' => self::ROWS],
            $email->getContext(),
        );
    }

    public function testPaymentNeedsConfirmation(): void
    {
        $email = PaymentFailedEmail::create(self::billing(), self::payment(PaymentPurpose::Renewal), true);
        $title = 'Your bank wants you to confirm your payment to PHPStan';

        self::assertEnvelope($email, $title, 'payment-failed');
        self::assertSame(['title' => $title, 'needs_confirmation' => true, 'is_renewal' => true, 'is_change' => false, 'rows' => self::ROWS], $email->getContext());
    }

    private static function assertEnvelope(TemplatedEmail $email, string $subject, string $template): void
    {
        self::assertEquals([new Address('sponsor@phpstan.org', 'PHPStan')], $email->getFrom());
        self::assertEquals([new Address('billing@example.com', 'Beispiel GmbH')], $email->getTo());
        self::assertSame($subject, $email->getSubject());
        self::assertSame(["emails/$template.html.twig", "emails/$template.txt.twig"], [$email->getHtmlTemplate(), $email->getTextTemplate()]);
    }

    private static function billing(): BillingDetails
    {
        return new BillingDetails('Beispiel GmbH', 'billing@example.com', 'Hauptstraße 1', 'Berlin', '10115', 'DE', null);
    }

    private static function payment(PaymentPurpose $purpose): PaymentRequested
    {
        return new PaymentRequested(
            PaymentId::fromString('in_1'),
            SponsorId::generate(),
            SponsorshipId::generate(),
            $purpose,
            Tier::SmallTeam,
            360_00,
            435_60,
            VatTreatment::EuropeanUnion,
            new Period(new DateTimeImmutable('2027-01-01T00:00:00Z'), new DateTimeImmutable('2028-01-01T00:00:00Z')),
        );
    }
}
