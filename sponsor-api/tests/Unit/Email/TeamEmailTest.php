<?php declare(strict_types = 1);

namespace App\Tests\Unit\Email;

use App\Email\SendDisputeEmail;
use App\Email\TeamEmail;
use App\Listing\ListingDetails;
use App\Listing\Logo;
use App\Payment\Event\PaymentRequested;
use App\Payment\PaymentId;
use App\Payment\PaymentPurpose;
use App\Sponsor\BillingDetails;
use App\Sponsor\SponsorId;
use App\Sponsorship\Ending;
use App\Sponsorship\EndReason;
use App\Sponsorship\Period;
use App\Sponsorship\SponsorshipId;
use App\Sponsorship\Tier;
use App\Vat\VatTreatment;
use Closure;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesNamespace;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

#[CoversClass(TeamEmail::class)]
#[CoversClass(SendDisputeEmail::class)]
#[UsesNamespace('App')]
final class TeamEmailTest extends TestCase
{
    /** @param Closure(): Email $create */
    #[DataProvider('emails')]
    public function testCreate(Closure $create, string $subject, string $text): void
    {
        $email = $create();

        self::assertEquals([new Address('sponsor@phpstan.org', 'PHPStan')], $email->getFrom());
        self::assertEquals([new Address('sponsor@phpstan.org')], $email->getTo());
        self::assertSame($subject, $email->getSubject());
        self::assertSame($text, $email->getTextBody());
    }

    public function testLogoIsAttached(): void
    {
        $logo = Logo::fromBase64(base64_encode('<svg/> <svg>'));
        $attachments = TeamEmail::logo(self::billing(), Tier::GoldCompany, null, $logo)->getAttachments();

        self::assertCount(1, $attachments);
        self::assertSame(['logo.svg', '<svg/> <svg>'], [$attachments[0]->getFilename(), $attachments[0]->getBody()]);
    }

    /** @return iterable<string, array{Closure(): Email, string, string}> */
    public static function emails(): iterable
    {
        $year = 'January 1st, 2027 - January 1st, 2028';

        yield 'paid' => [
            static fn () => TeamEmail::newSponsorship(self::billing(), self::payment(Tier::SmallTeam), true),
            'New sponsorship: Beispiel GmbH, Small Team',
            "Paid: €435.60 for $year\nEmail: billing@example.com\n",
        ];
        yield 'bank transfer' => [
            static fn () => TeamEmail::newSponsorship(self::billing(), self::payment(Tier::BronzeCompany), false),
            'New sponsorship: Beispiel GmbH, Bronze Company Sponsor',
            "To pay by bank transfer: €435.60 for $year\nEmail: billing@example.com\n",
        ];
        yield 'one-time' => [
            static fn () => TeamEmail::newSponsorship(self::billing(), self::payment(null), true),
            'New sponsorship: Beispiel GmbH, one-time',
            "Paid: €435.60\nEmail: billing@example.com\n",
        ];
        yield 'cancelled' => [static fn () => self::ending(null), 'Sponsorship cancelled: Beispiel GmbH, Small Team', "It ends on February 1st, 2027.\nEmail: billing@example.com\n"];
        yield 'ended' => [static fn () => self::ending(EndReason::Cancelled), 'Sponsorship ended: Beispiel GmbH, Small Team', "It was cancelled.\nEmail: billing@example.com\n"];
        yield 'not paid' => [static fn () => self::ending(EndReason::NotPaid), 'Sponsorship ended: Beispiel GmbH, Small Team', "The sponsor has not paid for it.\nEmail: billing@example.com\n"];
        yield 'taken back' => [static fn () => self::ending(EndReason::DisputeLost), 'Sponsorship ended: Beispiel GmbH, Small Team', "The bank took the payment back.\nEmail: billing@example.com\n"];
        yield 'dispute' => [
            static fn () => TeamEmail::dispute(self::billing(), new SendDisputeEmail('dp_1', 'in_1', 'pi_1', 435_60, 'fraudulent', 1799228788)),
            'Disputed payment: Beispiel GmbH, €435.60',
            "Reason: fraudulent\nAnswer by January 6th, 2027 in Stripe: https://dashboard.stripe.com/payments/pi_1\n",
        ];
        yield 'dispute without a deadline' => [
            static fn () => TeamEmail::dispute(self::billing(), new SendDisputeEmail('dp_1', 'in_1', 'pi_1', 435_60, 'fraudulent', null)),
            'Disputed payment: Beispiel GmbH, €435.60',
            "Reason: fraudulent\nAnswer in Stripe: https://dashboard.stripe.com/payments/pi_1\n",
        ];
        yield 'logo' => [static fn () => self::logo(null), 'Logo: Beispiel GmbH, Gold Company Sponsor', "Email: billing@example.com\n"];
        yield 'logo of a listed sponsor' => [
            static fn () => self::logo(new ListingDetails('Beispiel', 'https://beispiel.example')),
            'Logo: Beispiel GmbH, Gold Company Sponsor',
            "Name: Beispiel\nLink: https://beispiel.example\nEmail: billing@example.com\n",
        ];
        yield 'logo without a link' => [
            static fn () => self::logo(new ListingDetails('Beispiel', null)),
            'Logo: Beispiel GmbH, Gold Company Sponsor',
            "Name: Beispiel\nLink: none\nEmail: billing@example.com\n",
        ];
    }

    private static function logo(?ListingDetails $listing): Email
    {
        return TeamEmail::logo(self::billing(), Tier::GoldCompany, $listing, Logo::fromBase64(base64_encode('<svg>')));
    }

    private static function ending(?EndReason $reason): Email
    {
        return TeamEmail::ending(self::billing(), new Ending(Tier::SmallTeam, new DateTimeImmutable('2027-02-01T12:00:00Z'), $reason, 1));
    }

    private static function billing(): BillingDetails
    {
        return new BillingDetails('Beispiel GmbH', 'billing@example.com', 'Hauptstraße 1', 'Berlin', '10115', 'DE', null);
    }

    private static function payment(?Tier $tier): PaymentRequested
    {
        return new PaymentRequested(
            PaymentId::fromString('in_1'),
            SponsorId::generate(),
            SponsorshipId::generate(),
            $tier === null ? PaymentPurpose::OneTime : PaymentPurpose::FirstPeriod,
            $tier,
            360_00,
            435_60,
            VatTreatment::EuropeanUnion,
            $tier === null ? null : new Period(new DateTimeImmutable('2027-01-01T00:00:00Z'), new DateTimeImmutable('2028-01-01T00:00:00Z')),
        );
    }
}
