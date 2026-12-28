<?php declare(strict_types = 1);

namespace App\Tests\Unit\Sponsor;

use App\Sponsor\Event\BillingDetailsChanged;
use App\Sponsor\Event\CardUpdatedByBank;
use App\Sponsor\Event\EmailChanged;
use App\Sponsor\Event\EmailChangeRequested;
use App\Sponsor\Event\MandateRevoked;
use App\Sponsor\Event\PaymentMethodChanged;
use App\Sponsor\Event\SponsorErased;
use App\Sponsor\Event\SponsorRegistered;
use App\Sponsor\Event\StripeCustomerLinked;
use App\Sponsor\Event\VatIdChecked;
use App\Sponsor\PaymentMethod;
use App\Sponsor\PersonalDataId;
use App\Sponsor\Sponsor;
use App\Sponsor\SponsorId;
use App\Sponsor\SponsorRefused;
use App\Vat\VatTreatment;
use DateTimeImmutable;
use LogicException;
use Patchlevel\EventSourcing\Aggregate\AggregateRoot;
use Patchlevel\EventSourcing\PhpUnit\Test\AggregateRootTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(Sponsor::class)]
#[CoversClass(PaymentMethod::class)]
#[CoversClass(BillingDetailsChanged::class)]
#[CoversClass(CardUpdatedByBank::class)]
#[CoversClass(EmailChangeRequested::class)]
#[CoversClass(EmailChanged::class)]
#[CoversClass(MandateRevoked::class)]
#[CoversClass(PaymentMethodChanged::class)]
#[CoversClass(SponsorErased::class)]
#[CoversClass(SponsorRegistered::class)]
#[CoversClass(StripeCustomerLinked::class)]
#[CoversClass(VatIdChecked::class)]
#[UsesClass(VatTreatment::class)]
final class SponsorTest extends AggregateRootTestCase
{
    /** @return class-string<AggregateRoot> */
    protected function aggregateClass(): string
    {
        return Sponsor::class;
    }

    public function testRegister(): void
    {
        $this
            ->when(static fn () => Sponsor::register(self::id(), self::data(1), 'DE'))
            ->then(self::registered());
    }

    public function testLinksAStripeCustomerOnce(): void
    {
        $this
            ->given(self::registered())
            ->when(static function (Sponsor $sponsor): void {
                self::assertNull($sponsor->stripeCustomerId());
                $sponsor->linkStripeCustomer('cus_1');
                $sponsor->linkStripeCustomer('cus_1');
                self::assertSame('cus_1', $sponsor->stripeCustomerId());
            })
            ->then(new StripeCustomerLinked('cus_1'));
    }

    public function testNeverLinksASecondStripeCustomer(): void
    {
        $this
            ->given(self::registered(), new StripeCustomerLinked('cus_1'))
            ->when(static fn (Sponsor $sponsor) => $sponsor->linkStripeCustomer('cus_2'))
            ->expectsException(LogicException::class);
    }

    public function testKnowsItsCurrentDetails(): void
    {
        $this
            ->given(self::registered())
            ->when(static function (Sponsor $sponsor): void {
                self::assertEquals(self::data(1), $sponsor->detailsId());
                $sponsor->changeBillingDetails(self::data(2), 'SK');
                self::assertEquals(self::data(2), $sponsor->detailsId());
            })
            ->then(new BillingDetailsChanged(self::data(2), 'SK'));
    }

    public function testRecordsViesAnswersAboutCurrentDetailsOnly(): void
    {
        $now = self::now();
        $this
            ->given(self::registered())
            ->when(static function (Sponsor $sponsor) use ($now): void {
                $sponsor->vatIdChecked(self::data(1), true, $now, 'WAPI1');
                $sponsor->changeBillingDetails(self::data(2), 'SK');
                $sponsor->vatIdChecked(self::data(1), true, $now, 'WAPI2');
                $sponsor->vatIdChecked(self::data(2), false, $now, null);
            })
            ->then(
                new VatIdChecked(self::data(1), true, $now, 'WAPI1'),
                new BillingDetailsChanged(self::data(2), 'SK'),
                new VatIdChecked(self::data(2), false, $now, null),
            );
    }

    /** @param list<object> $given */
    #[DataProvider('vatTreatments')]
    public function testVatTreatment(array $given, VatTreatment $expected): void
    {
        $this
            ->given(...$given)
            ->when(static function (Sponsor $sponsor) use ($expected): void {
                self::assertSame($expected, $sponsor->vatTreatment(self::now()));
            })
            ->then();
    }

    /** @return iterable<string, array{list<object>, VatTreatment}> */
    public static function vatTreatments(): iterable
    {
        $confirmed = new VatIdChecked(self::data(1), true, self::now(), null);

        yield 'never confirmed' => [[self::registered()], VatTreatment::EuropeanUnion];
        yield 'confirmed' => [[self::registered(), $confirmed], VatTreatment::ReverseCharge];
        yield 'confirmed 14 days ago' => [[self::registered(), new VatIdChecked(self::data(1), true, self::now()->modify('-14 days'), null)], VatTreatment::ReverseCharge];
        yield 'confirmed too long ago' => [[self::registered(), new VatIdChecked(self::data(1), true, self::now()->modify('-14 days -1 second'), null)], VatTreatment::EuropeanUnion];
        yield 'no longer registered' => [[self::registered(), $confirmed, new VatIdChecked(self::data(1), false, self::now(), null)], VatTreatment::EuropeanUnion];
        yield 'other details in another country' => [[self::registered(), $confirmed, new BillingDetailsChanged(self::data(2), 'SK')], VatTreatment::EuropeanUnion];
        yield 'moved out of the EU' => [[self::registered(), $confirmed, new BillingDetailsChanged(self::data(2), 'US')], VatTreatment::OutsideEuropeanUnion];
        yield 'moved to Czechia' => [[self::registered(), $confirmed, new BillingDetailsChanged(self::data(2), 'CZ')], VatTreatment::Czech];
    }

    public function testEmailChangesWhenTheLinkIsOpenedInTime(): void
    {
        $this
            ->given(self::registered(), self::emailChange())
            ->when(static fn (Sponsor $sponsor) => $sponsor->confirmEmailChange('hash', self::data(5), self::now()->modify('-1 second')))
            ->then(new EmailChanged(self::data(5)));
    }

    /** @param list<object> $given */
    #[DataProvider('invalidLinks')]
    public function testRefusesInvalidLink(array $given, string $hash, DateTimeImmutable $now): void
    {
        $this
            ->given(self::registered(), ...$given)
            ->when(static fn (Sponsor $sponsor) => $sponsor->confirmEmailChange($hash, self::data(5), $now))
            ->expectsException(SponsorRefused::class);
    }

    /** @return iterable<string, array{list<object>, string, DateTimeImmutable}> */
    public static function invalidLinks(): iterable
    {
        $inTime = self::now()->modify('-1 second');
        yield 'nothing requested' => [[], 'hash', $inTime];
        yield 'another link' => [[self::emailChange()], 'other', $inTime];
        yield 'expired' => [[self::emailChange()], 'hash', self::now()];
        yield 'used' => [[self::emailChange(), new EmailChanged(self::data(5))], 'hash', $inTime];
        yield 'replaced' => [[self::emailChange(), new EmailChangeRequested(self::data(4), 'newer', self::now())], 'hash', $inTime];
        yield 'erased' => [[self::emailChange(), new SponsorErased($inTime)], 'hash', $inTime];
    }

    public function testNewAddressIsKnownBeforeTheChangeAndItsDetailsAfterIt(): void
    {
        $this
            ->given(self::registered(), new VatIdChecked(self::data(1), true, self::now(), null), self::emailChange())
            ->when(static function (Sponsor $sponsor): void {
                $inTime = self::now()->modify('-1 second');
                self::assertEquals(self::data(3), $sponsor->requestedEmailId('hash', $inTime));
                $sponsor->confirmEmailChange('hash', self::data(5), $inTime);
                self::assertEquals(self::data(5), $sponsor->detailsId());
                // the VAT ID is the same
                self::assertTrue($sponsor->isVatIdConfirmed(self::now()));
            })
            ->then(new EmailChanged(self::data(5)));
    }

    public function testRequestsEmailChange(): void
    {
        $this
            ->given(self::registered())
            ->when(static fn (Sponsor $sponsor) => $sponsor->requestEmailChange(self::data(3), 'hash', self::now()->modify('-24 hours')))
            ->then(self::emailChange());
    }

    public function testSavesEachPaymentMethodOnce(): void
    {
        $this
            ->given(self::registered())
            ->when(static function (Sponsor $sponsor): void {
                $sponsor->paymentMethodChanged(self::card());
                $sponsor->paymentMethodChanged(self::card());
                $sponsor->paymentMethodChanged(self::sepa());
            })
            ->then(new PaymentMethodChanged(self::card()), new PaymentMethodChanged(self::sepa()));
    }

    #[DataProvider('replacedCards')]
    public function testRecordsAReplacedCardOnce(PaymentMethod $replacement): void
    {
        $this
            ->given(self::registered(), new PaymentMethodChanged(self::card()))
            ->when(static function (Sponsor $sponsor) use ($replacement): void {
                self::assertEquals(self::card(), $sponsor->paymentMethod());
                $sponsor->cardUpdatedByBank(self::card());
                $sponsor->cardUpdatedByBank($replacement);
                $sponsor->cardUpdatedByBank($replacement);
                self::assertEquals($replacement, $sponsor->paymentMethod());
            })
            ->then(new CardUpdatedByBank($replacement));
    }

    /** @return iterable<string, array{PaymentMethod}> */
    public static function replacedCards(): iterable
    {
        yield 'number' => [PaymentMethod::card('pm_1', 'visa', '1881', 4, 2028)];
        yield 'month' => [PaymentMethod::card('pm_1', 'visa', '4242', 5, 2028)];
        yield 'year' => [PaymentMethod::card('pm_1', 'visa', '4242', 4, 2031)];
    }

    public function testIgnoresAReplacedCardThatIsNoLongerUsed(): void
    {
        $this
            ->given(self::registered(), new PaymentMethodChanged(self::card()), new PaymentMethodChanged(self::sepa()))
            ->when(static fn (Sponsor $sponsor) => $sponsor->cardUpdatedByBank(PaymentMethod::card('pm_1', 'visa', '1881', 4, 2031)))
            ->then();
    }

    public function testRevokesTheCurrentMandateOnce(): void
    {
        $this
            ->given(self::registered(), new PaymentMethodChanged(self::sepa()))
            ->when(static function (Sponsor $sponsor): void {
                $sponsor->mandateRevoked('OLDER');
                $sponsor->mandateRevoked('MANDATE');
                $sponsor->mandateRevoked('MANDATE');
            })
            ->then(new MandateRevoked('MANDATE'));
    }

    public function testErasesOnceAndRecordsNothingAfterwards(): void
    {
        $this
            ->given(self::registered(), new PaymentMethodChanged(self::sepa()))
            ->when(static function (Sponsor $sponsor): void {
                $sponsor->erase(self::now());
                $sponsor->erase(self::now());
                $sponsor->vatIdChecked(self::data(1), true, self::now(), null);
                $sponsor->paymentMethodChanged(self::card());
                $sponsor->cardUpdatedByBank(self::card());
                $sponsor->cardUpdatedByBank(PaymentMethod::card('pm_2', 'visa', '1881', 4, 2031));
                $sponsor->mandateRevoked('MANDATE');
            })
            ->then(new SponsorErased(self::now()));
    }

    public function testErasedSponsorCannotChangeDetails(): void
    {
        $this
            ->given(self::registered(), new SponsorErased(self::now()))
            ->when(static fn (Sponsor $sponsor) => $sponsor->changeBillingDetails(self::data(2), 'SK'))
            ->expectsException(SponsorRefused::class);
    }

    public function testErasedSponsorCannotChangeEmail(): void
    {
        $this
            ->given(self::registered(), new SponsorErased(self::now()))
            ->when(static fn (Sponsor $sponsor) => $sponsor->requestEmailChange(self::data(3), 'hash', self::now()))
            ->expectsException(SponsorRefused::class);
    }

    private static function registered(): SponsorRegistered
    {
        return new SponsorRegistered(self::id(), self::data(1), 'DE');
    }

    private static function emailChange(): EmailChangeRequested
    {
        return new EmailChangeRequested(self::data(3), 'hash', self::now());
    }

    private static function card(): PaymentMethod
    {
        return PaymentMethod::card('pm_1', 'visa', '4242', 4, 2028);
    }

    private static function sepa(): PaymentMethod
    {
        return PaymentMethod::sepaDebit('pm_2', '3000', 'MANDATE');
    }

    private static function id(): SponsorId
    {
        return SponsorId::fromString('01941f29-7c00-7000-8000-000000000002');
    }

    private static function data(int $number): PersonalDataId
    {
        return PersonalDataId::fromString('01941f29-7c00-7000-8000-10000000000' . $number);
    }

    private static function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('2027-01-01T12:00:00Z');
    }
}
