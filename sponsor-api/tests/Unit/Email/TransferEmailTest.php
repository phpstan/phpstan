<?php declare(strict_types = 1);

namespace App\Tests\Unit\Email;

use App\Email\SendTransferEmail;
use App\Email\TransferEmail;
use App\Email\TransferNotice;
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
use Symfony\Component\Mime\Email;

#[CoversClass(TransferEmail::class)]
#[UsesNamespace('App')]
final class TransferEmailTest extends TestCase
{
    #[TestWith([TransferNotice::Issued, 'Proforma invoice for your PHPStan sponsorship', false])]
    #[TestWith([TransferNotice::Overdue, 'Your PHPStan sponsorship payment is overdue', true])]
    public function testToTheSponsor(TransferNotice $notice, string $title, bool $isOverdue): void
    {
        $email = self::create($notice);

        self::assertInstanceOf(TemplatedEmail::class, $email);
        self::assertEquals([new Address('sponsor@phpstan.org', 'PHPStan')], $email->getFrom());
        self::assertEquals([new Address('billing@example.com', 'Beispiel GmbH')], $email->getTo());
        self::assertSame($title, $email->getSubject());
        self::assertSame(['emails/transfer.html.twig', 'emails/transfer.txt.twig'], [$email->getHtmlTemplate(), $email->getTextTemplate()]);
        self::assertSame(['title' => $title, 'is_overdue' => $isOverdue, 'rows' => [
            'Sponsorship' => 'Bronze Company Sponsor',
            'Period' => 'January 1st, 2027 - January 1st, 2028',
            'Proforma invoice' => '1-2027-0001',
            'To pay' => '€1,452.00',
            'Due date' => 'January 15th, 2027',
            'IBAN' => 'CZ65 0800',
            'BIC' => 'GIBACZPX',
            'Payment reference' => '20270001',
        ]], $email->getContext());
        $attachment = $email->getAttachments()[0];
        self::assertSame(['%PDF-', 'PHPStan-proforma-invoice-1-2027-0001.pdf', 'application/pdf'], [$attachment->getBody(), $attachment->getFilename(), $attachment->getContentType()]);
    }

    public function testToUs(): void
    {
        $email = self::create(TransferNotice::LongOverdue);

        self::assertEquals([new Address('sponsor@phpstan.org', 'PHPStan')], $email->getFrom());
        self::assertEquals([new Address('sponsor@phpstan.org')], $email->getTo());
        self::assertSame('Proforma invoice 1-2027-0001 of Beispiel GmbH is long overdue', $email->getSubject());
        self::assertSame(
            "€1,452.00 was due on January 15th, 2027 and has not arrived: https://app.fakturoid.cz/42\n\nTo end the sponsorship, delete its recurring invoice in Fakturoid.\n",
            $email->getTextBody(),
        );
    }

    private static function create(TransferNotice $notice): Email
    {
        return TransferEmail::create(
            new BillingDetails('Beispiel GmbH', 'billing@example.com', 'Hauptstraße 1', 'Berlin', '10115', 'DE', null),
            new PaymentRequested(
                PaymentId::ofFakturoidInvoice(42),
                SponsorId::fromString('01941f29-7c00-7000-8000-000000000002'),
                SponsorshipId::fromString('01941f29-7c00-7000-8000-000000000001'),
                PaymentPurpose::FirstPeriod,
                Tier::BronzeCompany,
                1200_00,
                1452_00,
                VatTreatment::EuropeanUnion,
                new Period(new DateTimeImmutable('2027-01-01T00:00:00Z'), new DateTimeImmutable('2028-01-01T00:00:00Z')),
            ),
            new SendTransferEmail($notice, 'fakturoid-42', '1-2027-0001', 'fakturoid-42-proforma.pdf', '2027-01-15', 'CZ65 0800', 'GIBACZPX', '20270001', 'https://app.fakturoid.cz/42'),
            '%PDF-',
        );
    }
}
