<?php declare(strict_types = 1);

namespace App\Tests\Unit\Email;

use App\Email\VatNoticeEmail;
use App\Sponsor\BillingDetails;
use App\Vat\Price;
use App\Vat\VatTreatment;
use App\Vat\ViesAnswer;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\Attributes\UsesNamespace;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mime\Address;

#[CoversClass(VatNoticeEmail::class)]
#[UsesNamespace('App')]
final class VatNoticeEmailTest extends TestCase
{
    #[TestWith([ViesAnswer::NotRegistered, false, 'VAT will be added to your PHPStan sponsorship'])]
    #[TestWith([ViesAnswer::Unavailable, true, 'VAT may be added to your PHPStan sponsorship'])]
    public function testCreate(ViesAnswer $vies, bool $isUnanswered, string $title): void
    {
        $email = VatNoticeEmail::create(
            new BillingDetails('Beispiel GmbH', 'billing@example.com', 'Hauptstraße 1', 'Berlin', '10115', 'DE', '123 456 789'),
            Price::of(6000_00, VatTreatment::EuropeanUnion),
            new DateTimeImmutable('2027-02-01T12:00:00Z'),
            $vies,
        );

        self::assertEquals([new Address('sponsor@phpstan.org', 'PHPStan')], $email->getFrom());
        self::assertEquals([new Address('billing@example.com', 'Beispiel GmbH')], $email->getTo());
        self::assertSame($title, $email->getSubject());
        self::assertSame(['emails/vat-notice.html.twig', 'emails/vat-notice.txt.twig'], [$email->getHtmlTemplate(), $email->getTextTemplate()]);
        self::assertSame([
            'title' => $title,
            'is_unanswered' => $isUnanswered,
            'rows' => [
                'VAT ID' => 'DE123456789',
                'Next payment' => 'February 1st, 2027',
                'Price' => '€7,260.00 with VAT, instead of €6,000.00',
            ],
        ], $email->getContext());
    }
}
