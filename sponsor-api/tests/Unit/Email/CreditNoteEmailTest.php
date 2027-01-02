<?php declare(strict_types = 1);

namespace App\Tests\Unit\Email;

use App\Email\CreditNoteEmail;
use App\Invoicing\Event\CreditNoteIssued;
use App\Payment\Event\PaymentRequested;
use App\Payment\PaymentId;
use App\Payment\PaymentPurpose;
use App\Sponsor\BillingDetails;
use App\Sponsor\SponsorId;
use App\Sponsorship\SponsorshipId;
use App\Sponsorship\Tier;
use App\Vat\VatTreatment;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\Attributes\UsesNamespace;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mime\Address;

#[CoversClass(CreditNoteEmail::class)]
#[UsesNamespace('App')]
final class CreditNoteEmailTest extends TestCase
{
    #[TestWith([false, 'Your refund from PHPStan', null, 'One-time'])]
    #[TestWith([true, 'Your payment to PHPStan was returned', Tier::SmallTeam, 'Small Team'])]
    public function testCreate(bool $isDispute, string $title, ?Tier $tier, string $sponsorship): void
    {
        $sponsorId = SponsorId::generate();
        $email = CreditNoteEmail::create(
            new BillingDetails('Beispiel GmbH', 'billing@example.com', 'Hauptstraße 1', 'Berlin', '10115', 'DE', null),
            new PaymentRequested(PaymentId::fromString('in_1'), $sponsorId, SponsorshipId::generate(), PaymentPurpose::OneTime, $tier, 360_00, 435_60, VatTreatment::EuropeanUnion, null),
            '2027-0001',
            new CreditNoteIssued($sponsorId, 're_1', 50, '2027-0002', 100_00, '2027-02-01', 're_1.pdf'),
            $isDispute,
            '%PDF-',
        );

        self::assertEquals([new Address('sponsor@phpstan.org', 'PHPStan')], $email->getFrom());
        self::assertEquals([new Address('billing@example.com', 'Beispiel GmbH')], $email->getTo());
        self::assertSame($title, $email->getSubject());
        self::assertSame(['emails/credit-note.html.twig', 'emails/credit-note.txt.twig'], [$email->getHtmlTemplate(), $email->getTextTemplate()]);
        self::assertSame([
            'title' => $title,
            'is_dispute' => $isDispute,
            'rows' => ['Sponsorship' => $sponsorship, 'Returned' => '€100.00', 'Invoice' => '2027-0001', 'Credit note' => '2027-0002'],
        ], $email->getContext());
        $attachment = $email->getAttachments()[0];
        self::assertSame(['%PDF-', 'PHPStan-credit-note-2027-0002.pdf', 'application/pdf'], [$attachment->getBody(), $attachment->getFilename(), $attachment->getContentType()]);
    }
}
