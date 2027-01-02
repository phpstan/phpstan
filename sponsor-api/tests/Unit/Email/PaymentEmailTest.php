<?php declare(strict_types = 1);

namespace App\Tests\Unit\Email;

use App\Email\PaymentEmail;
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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesNamespace;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mime\Address;

#[CoversClass(PaymentEmail::class)]
#[UsesNamespace('App')]
final class PaymentEmailTest extends TestCase
{
    /** @param array<string, string> $rows */
    #[DataProvider('payments')]
    public function testCreate(PaymentPurpose $purpose, ?Tier $tier, int $total, string $title, array $rows): void
    {
        $email = PaymentEmail::create(
            new BillingDetails('Beispiel GmbH', 'billing@example.com', 'Hauptstraße 1', 'Berlin', '10115', 'DE', null),
            new PaymentRequested(
                PaymentId::fromString('in_1'),
                SponsorId::fromString('01941f29-7c00-7000-8000-000000000002'),
                SponsorshipId::fromString('01941f29-7c00-7000-8000-000000000001'),
                $purpose,
                $tier,
                1_00,
                $total,
                VatTreatment::EuropeanUnion,
                $tier === null ? null : new Period(new DateTimeImmutable('2027-01-01T00:00:00Z'), new DateTimeImmutable('2028-01-01T00:00:00Z')),
            ),
            '2027-0001',
            '%PDF-',
        );

        self::assertEquals([new Address('sponsor@phpstan.org', 'PHPStan')], $email->getFrom());
        self::assertEquals([new Address('billing@example.com', 'Beispiel GmbH')], $email->getTo());
        self::assertSame($title, $email->getSubject());
        self::assertSame(['emails/payment.html.twig', 'emails/payment.txt.twig'], [$email->getHtmlTemplate(), $email->getTextTemplate()]);
        self::assertSame(['title' => $title, 'rows' => $rows], $email->getContext());
        self::assertCount(1, $email->getAttachments());
        $attachment = $email->getAttachments()[0];
        self::assertSame(['%PDF-', 'PHPStan-invoice-2027-0001.pdf', 'application/pdf'], [$attachment->getBody(), $attachment->getFilename(), $attachment->getContentType()]);
    }

    /** @return iterable<string, array{PaymentPurpose, ?Tier, int, string, array<string, string>}> */
    public static function payments(): iterable
    {
        yield 'first period' => [
            PaymentPurpose::FirstPeriod,
            Tier::GoldCompany,
            7260_00,
            'Thank you for sponsoring PHPStan',
            ['Sponsorship' => 'Gold Company Sponsor', 'Period' => 'January 1st, 2027 - January 1st, 2028', 'Paid' => '€7,260.00', 'Invoice' => '2027-0001'],
        ];
        yield 'renewal' => [
            PaymentPurpose::Renewal,
            Tier::IndividualDeveloper,
            6_05,
            'Your PHPStan sponsorship was renewed',
            ['Sponsorship' => 'Individual Developer', 'Period' => 'January 1st, 2027 - January 1st, 2028', 'Paid' => '€6.05', 'Invoice' => '2027-0001'],
        ];
        yield 'change' => [
            PaymentPurpose::Change,
            Tier::BronzeCompany,
            45_08,
            'Your PHPStan sponsorship has changed',
            ['Sponsorship' => 'Bronze Company Sponsor', 'Period' => 'January 1st, 2027 - January 1st, 2028', 'Paid' => '€45.08', 'Invoice' => '2027-0001'],
        ];
        yield 'one-time' => [
            PaymentPurpose::OneTime,
            null,
            60_50,
            'Thank you for sponsoring PHPStan',
            ['Sponsorship' => 'One-time', 'Paid' => '€60.50', 'Invoice' => '2027-0001'],
        ];
    }
}
