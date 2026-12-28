<?php declare(strict_types = 1);

namespace App\Tests\Email;

use App\Email\ConfirmationEmail;
use App\Email\PaymentEmail;
use App\Email\SignInEmail;
use App\Email\VatNoticeEmail;
use App\Payment\Event\PaymentRequested;
use App\Payment\PaymentId;
use App\Payment\PaymentPurpose;
use App\Sponsor\BillingDetails;
use App\Sponsor\SponsorId;
use App\Sponsorship\Period;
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

/** Sends every email to MAILER_DSN. The screenshots in emails/visual-tests are taken of what Mailpit received, found by the recipient. */
#[CoversNothing]
final class SampleEmailsTest extends KernelTestCase
{
    #[DataProvider('emails')]
    public function testSend(TemplatedEmail $email): void
    {
        $sent = self::getContainer()->get(TransportInterface::class)->send($email);

        self::assertNotNull($sent);
        self::assertStringNotContainsString('{{', $sent->toString());
    }

    /** @return iterable<string, array{TemplatedEmail}> */
    public static function emails(): iterable
    {
        yield 'confirmation' => [ConfirmationEmail::create('confirmation@example.com', '482913')];
        yield 'sign-in' => [SignInEmail::create('sign-in@example.com', 'https://phpstan.org/sponsor/manage#token', false)];
        yield 'sign-in-from-form' => [SignInEmail::create('sign-in-from-form@example.com', 'https://phpstan.org/sponsor/manage#token', true)];
        yield 'payment' => [self::payment('payment', PaymentPurpose::FirstPeriod, Tier::GoldCompany, 7260_00)];
        yield 'payment-renewal' => [self::payment('payment-renewal', PaymentPurpose::Renewal, Tier::SmallTeam, 36_30)];
        yield 'payment-change' => [self::payment('payment-change', PaymentPurpose::Change, Tier::BronzeCompany, 45_08)];
        yield 'payment-one-time' => [self::payment('payment-one-time', PaymentPurpose::OneTime, null, 60_50)];
        yield 'vat-notice' => [self::vatNotice('vat-notice', ViesAnswer::NotRegistered)];
        yield 'vat-notice-unanswered' => [self::vatNotice('vat-notice-unanswered', ViesAnswer::Unavailable)];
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

    private static function payment(string $name, PaymentPurpose $purpose, ?Tier $tier, int $total): TemplatedEmail
    {
        return PaymentEmail::create(
            new BillingDetails('Beispiel & Söhne GmbH', $name . '@example.com', 'Hauptstraße 1', 'Berlin', '10115', 'DE', null),
            new PaymentRequested(
                PaymentId::fromString('in_1'),
                SponsorId::generate(),
                SponsorshipId::generate(),
                $purpose,
                $tier,
                $total,
                $total,
                VatTreatment::EuropeanUnion,
                $tier === null ? null : new Period(new DateTimeImmutable('2027-01-01T00:00:00Z'), new DateTimeImmutable('2028-01-01T00:00:00Z')),
            ),
            '2027-0001',
            '%PDF-',
        );
    }
}
