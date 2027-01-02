<?php declare(strict_types = 1);

namespace App\Tests\Unit\Email;

use App\Email\PaymentMethodEmail;
use App\Email\RenewalEmail;
use App\Email\ScheduledChangeEmail;
use App\Sponsor\BillingDetails;
use App\Sponsor\PaymentMethod;
use App\Sponsorship\Frequency;
use App\Sponsorship\Plan;
use App\Sponsorship\RenewalNotice;
use App\Sponsorship\ScheduledChange;
use App\Sponsorship\Tier;
use App\Vat\Price;
use App\Vat\VatTreatment;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\Attributes\UsesNamespace;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mime\Address;

#[CoversClass(RenewalEmail::class)]
#[CoversClass(ScheduledChangeEmail::class)]
#[CoversClass(PaymentMethodEmail::class)]
#[UsesNamespace('App')]
final class RenewalEmailsTest extends TestCase
{
    public function testRenewal(): void
    {
        $email = self::renewal(RenewalNotice::Renews);

        self::assertEnvelope($email, 'Your PHPStan sponsorship renews soon', 'renewal');
        self::assertSame(['title' => 'Your PHPStan sponsorship renews soon', 'card_expires' => false, 'rows' => [
            'Sponsorship' => 'Small Team',
            'Next payment' => 'February 1st, 2027',
            'To pay' => '€435.60',
            'Payment method' => 'Visa ending 4242, expires 01/2027',
        ]], $email->getContext());
    }

    /** The price is left out, because it may still depend on VIES. */
    public function testCardExpires(): void
    {
        $email = self::renewal(RenewalNotice::CardExpires);

        self::assertEnvelope($email, 'Your card expires before your next payment', 'renewal');
        self::assertSame(['title' => 'Your card expires before your next payment', 'card_expires' => true, 'rows' => [
            'Sponsorship' => 'Small Team',
            'Next payment' => 'February 1st, 2027',
            'Payment method' => 'Visa ending 4242, expires 01/2027',
        ]], $email->getContext());
    }

    #[TestWith([Frequency::Monthly, 30_00, '€36.30 a month'])]
    #[TestWith([Frequency::Annual, 360_00, '€435.60 a year'])]
    public function testScheduledChange(Frequency $frequency, int $netPrice, string $price): void
    {
        $change = new ScheduledChange(new Plan(Tier::SmallTeam, $frequency, $netPrice), new DateTimeImmutable('2027-02-01T12:00:00Z'), 1);
        $email = ScheduledChangeEmail::create(self::billing(), $change, VatTreatment::EuropeanUnion);

        self::assertEnvelope($email, 'Your PHPStan sponsorship will change', 'scheduled-change');
        self::assertSame(
            ['title' => 'Your PHPStan sponsorship will change', 'rows' => ['New sponsorship' => 'Small Team', 'Starts on' => 'February 1st, 2027', 'Price' => $price]],
            $email->getContext(),
        );
    }

    public function testPaymentMethod(): void
    {
        $email = PaymentMethodEmail::create(self::billing(), PaymentMethod::sepaDebit('pm_1', '3000'));

        self::assertEnvelope($email, 'Your PHPStan sponsorship has a new payment method', 'payment-method');
        self::assertSame(
            ['title' => 'Your PHPStan sponsorship has a new payment method', 'rows' => ['Payment method' => 'SEPA Direct Debit, IBAN ending 3000']],
            $email->getContext(),
        );
    }

    private static function renewal(RenewalNotice $notice): TemplatedEmail
    {
        return RenewalEmail::create(
            self::billing(),
            $notice,
            new Plan(Tier::SmallTeam, Frequency::Annual, 360_00),
            Price::of(360_00, VatTreatment::EuropeanUnion),
            PaymentMethod::card('pm_1', 'visa', '4242', 1, 2027),
            new DateTimeImmutable('2027-02-01T12:00:00Z'),
        );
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
}
