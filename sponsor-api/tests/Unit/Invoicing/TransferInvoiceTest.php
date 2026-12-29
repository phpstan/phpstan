<?php declare(strict_types = 1);

namespace App\Tests\Unit\Invoicing;

use App\Email\SendTransferEmail;
use App\Email\TransferNotice;
use App\Invoicing\FakturoidInvoice;
use App\Invoicing\TransferInvoice;
use App\Invoicing\TransferInvoiceRecorder;
use App\Payment\Event\PaymentAbandoned;
use App\Payment\Event\PaymentRequested;
use App\Payment\Event\PaymentReverted;
use App\Payment\Event\PaymentSucceeded;
use App\Payment\Payment;
use App\Payment\PaymentId;
use App\Payment\PaymentMethodType;
use App\Payment\PaymentPurpose;
use App\Sponsor\SponsorId;
use App\Sponsorship\Event\SponsorshipRenewed;
use App\Sponsorship\Event\UpgradeInvoiced;
use App\Sponsorship\Frequency;
use App\Sponsorship\Period;
use App\Sponsorship\Sponsorship;
use App\Sponsorship\SponsorshipId;
use App\Sponsorship\Tier;
use App\Tests\TestPlan;
use App\Vat\VatTreatment;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesNamespace;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

/** @phpstan-import-type Json from TransferInvoice */
#[CoversClass(TransferInvoice::class)]
#[CoversClass(TransferInvoiceRecorder::class)]
#[CoversClass(SendTransferEmail::class)]
#[UsesNamespace('App')]
final class TransferInvoiceTest extends TestCase
{
    private const string ID = '01941f29-7c00-7000-8000-000000000001';
    private const string UPGRADE = self::ID . '-silver-company-360000-2028-01-01';

    /**
     * @param array<string, mixed> $change
     * @param list<TransferNotice> $notices
     */
    #[DataProvider('emails')]
    public function testEmails(array $change, string $now, array $notices): void
    {
        $emails = self::invoice($change)->emails(new DateTimeImmutable($now));

        self::assertEquals(array_map(static fn (TransferNotice $notice) => new SendTransferEmail(
            $notice,
            'fakturoid-42',
            '1-2027-0001',
            'fakturoid-42-proforma.pdf',
            '2027-01-15',
            'CZ65 0800',
            'GIBACZPX',
            '20270001',
            'https://app.fakturoid.cz/42',
        ), $notices), $emails);
    }

    /** @return iterable<string, array{array<string, mixed>, string, list<TransferNotice>}> */
    public static function emails(): iterable
    {
        $overdue = ['status' => 'overdue'];

        yield 'issued' => [[], '2027-01-01T00:00:00Z', [TransferNotice::Issued]];
        yield 'overdue' => [$overdue, '2027-02-13T23:59:59Z', [TransferNotice::Issued, TransferNotice::Overdue]];
        yield 'long overdue' => [$overdue, '2027-02-14T00:00:00Z', [TransferNotice::Issued, TransferNotice::Overdue, TransferNotice::LongOverdue]];
        yield 'paid' => [['status' => 'paid', 'paid_on' => '2027-01-05'], '2027-03-01T00:00:00Z', []];
        yield 'uncollectible' => [['status' => 'uncollectible'], '2027-03-01T00:00:00Z', []];
        yield 'cancelled' => [['status' => 'cancelled'], '2027-03-01T00:00:00Z', []];
    }

    public function testMissingBankDetails(): void
    {
        $email = self::invoice(['iban' => null, 'swift_bic' => null, 'variable_symbol' => null])->emails(new DateTimeImmutable('2027-01-01'))[0];

        self::assertSame(['', '', ''], [$email->iban, $email->bic, $email->variableSymbol]);
    }

    public function testAmountsAreInCents(): void
    {
        // in binary, the first is a bit less than 829 cents and the second a bit more than 110
        $invoice = self::invoice(['subtotal' => '8.29', 'total' => '1.1']);

        self::assertSame([8_29, 1_10], [$invoice->netAmount, $invoice->totalAmount]);
    }

    public function testOverdue(): void
    {
        self::assertFalse(self::invoice([])->isOverdue);
        self::assertTrue(self::invoice(['status' => 'overdue'])->isOverdue);
    }

    public function testListPairsProformasWithTheirInvoices(): void
    {
        $list = self::list(
            ['id' => 52, 'document_type' => 'final_invoice', 'number' => '2027-0008', 'related_id' => 44],
            ['id' => 51, 'document_type' => 'invoice', 'number' => '2027-0007', 'custom_id' => 'in_1'],
            ['id' => 45],
            ['id' => 44, 'related_id' => 52],
            ['id' => 43, 'custom_id' => null],
            ['id' => 42, 'custom_id' => '01941f29-7c00-7000-8000-000000000009'],
        );

        self::assertSame([44, 45], array_map(static fn (TransferInvoice $invoice) => $invoice->proforma->id, $list));
        self::assertEquals([new FakturoidInvoice(52, '2027-0008'), null], array_map(static fn (TransferInvoice $invoice) => $invoice->invoice, $list));
    }

    /** @param list<array<string, mixed>> $changes */
    #[DataProvider('years')]
    public function testIsYearUnpaid(array $changes, bool $expected): void
    {
        self::assertSame($expected, TransferInvoice::isYearUnpaid(self::list(...$changes)));
    }

    /** @return iterable<string, array{list<array<string, mixed>>, bool}> */
    public static function years(): iterable
    {
        $paid = ['status' => 'paid', 'paid_on' => '2027-01-05'];

        yield 'nothing yet' => [[], false];
        yield 'open' => [[[]], true];
        yield 'overdue' => [[['status' => 'overdue']], true];
        yield 'paid' => [[$paid], false];
        yield 'written off' => [[['status' => 'uncollectible']], false];
        yield 'only an upgrade is unpaid' => [[$paid, ['id' => 43, 'custom_id' => self::UPGRADE]], false];
        yield 'only the upgrade is paid' => [[[], $paid + ['id' => 43, 'custom_id' => self::UPGRADE]], true];
        yield 'the next year is unpaid' => [[$paid, ['id' => 43]], true];
        yield 'only the previous year is unpaid' => [[[], $paid + ['id' => 43]], false];
    }

    public function testUnknownTier(): void
    {
        $this->expectException(UnexpectedValueException::class);

        self::invoice(['tags' => ['phpstan-sponsorship', 'customer-cz']]);
    }

    public function testFirstInvoice(): void
    {
        $payment = self::record(self::invoice([]), null, self::sponsorship());

        self::assertEquals([self::requested(PaymentPurpose::FirstPeriod, Tier::BronzeCompany, 1200_00, 1452_00, self::year(2027))], $payment->releaseEvents());
    }

    public function testRenewalStartsTheNextYear(): void
    {
        $sponsorship = self::sponsorship();
        $payment = self::record(self::invoice(['issued_on' => '2028-01-01']), null, $sponsorship);

        self::assertEquals([self::requested(PaymentPurpose::Renewal, Tier::BronzeCompany, 1200_00, 1452_00, self::year(2028))], $payment->releaseEvents());
        self::assertEquals([new SponsorshipRenewed(self::year(2028))], $sponsorship->releaseEvents());
    }

    public function testUpgrade(): void
    {
        $sponsorship = self::sponsorship();
        $sponsorship->change(TestPlan::of(Tier::SilverCompany, Frequency::Annual), new DateTimeImmutable('2027-04-11T00:00:00Z'));
        $sponsorship->releaseEvents();
        $payment = self::record(self::invoice([
            'custom_id' => self::UPGRADE,
            'issued_on' => '2027-04-11',
            'subtotal' => '1742.47',
            'total' => '2108.39',
            'tags' => ['phpstan-sponsorship', 'silver-company', 'customer-cz'],
        ]), null, $sponsorship);

        $rest = new Period(new DateTimeImmutable('2027-04-11T00:00:00Z'), new DateTimeImmutable('2028-01-01T00:00:00Z'));
        self::assertEquals([self::requested(PaymentPurpose::Change, Tier::SilverCompany, 1742_47, 2108_39, $rest)], $payment->releaseEvents());
        self::assertEquals([new UpgradeInvoiced(self::UPGRADE)], $sponsorship->releaseEvents());
    }

    public function testPaymentFollowsFakturoid(): void
    {
        $sponsorship = self::sponsorship();
        $payment = self::record(self::invoice([]), null, $sponsorship);
        $payment->releaseEvents();
        foreach ([['status' => 'paid', 'paid_on' => '2027-01-05'], [], [], ['status' => 'uncollectible'], ['status' => 'uncollectible']] as $change) {
            self::assertSame($payment, self::record(self::invoice($change), $payment, $sponsorship));
        }

        self::assertEquals([
            new PaymentSucceeded(new DateTimeImmutable('2027-01-05T00:00:00Z'), PaymentMethodType::BankTransfer, null),
            new PaymentReverted(),
            new PaymentAbandoned(),
        ], $payment->releaseEvents());
    }

    private static function record(TransferInvoice $invoice, ?Payment $payment, Sponsorship $sponsorship): Payment
    {
        return TransferInvoiceRecorder::record($invoice, $payment, SponsorshipId::fromString(self::ID), $sponsorship);
    }

    private static function sponsorship(): Sponsorship
    {
        $sponsorship = Sponsorship::startByTransfer(
            SponsorshipId::fromString(self::ID),
            SponsorId::fromString('01941f29-7c00-7000-8000-000000000002'),
            TestPlan::of(Tier::BronzeCompany, Frequency::Annual),
            'DE',
            new DateTimeImmutable('2027-01-01T10:00:00Z'),
        );
        $sponsorship->linkFakturoidGenerator(7);
        $sponsorship->releaseEvents();

        return $sponsorship;
    }

    private static function requested(PaymentPurpose $purpose, Tier $tier, int $net, int $total, Period $period): PaymentRequested
    {
        return new PaymentRequested(
            PaymentId::fromString('fakturoid-42'),
            SponsorId::fromString('01941f29-7c00-7000-8000-000000000002'),
            SponsorshipId::fromString(self::ID),
            $purpose,
            $tier,
            $net,
            $total,
            VatTreatment::Czech,
            $period,
            '2027-01-15',
        );
    }

    private static function year(int $year): Period
    {
        return new Period(new DateTimeImmutable($year . '-01-01T00:00:00Z'), new DateTimeImmutable($year + 1 . '-01-01T00:00:00Z'));
    }

    /** @param array<string, mixed> $change */
    private static function invoice(array $change): TransferInvoice
    {
        return self::list($change)[0];
    }

    /**
     * @param array<string, mixed> ...$changes
     * @return list<TransferInvoice>
     */
    private static function list(array ...$changes): array
    {
        return TransferInvoice::listFromFakturoid(array_map(self::json(...), array_values($changes)), SponsorshipId::fromString(self::ID));
    }

    /**
     * @param array<string, mixed> $change
     * @return Json
     */
    private static function json(array $change): array
    {
        /** @var Json */
        return $change + [
            'id' => 42,
            'document_type' => 'proforma',
            'related_id' => null,
            'number' => '1-2027-0001',
            'custom_id' => self::ID,
            'status' => 'open',
            'issued_on' => '2027-01-01',
            'due_on' => '2027-01-15',
            'paid_on' => null,
            'subtotal' => '1200.0',
            'total' => '1452.0',
            'tags' => ['phpstan-sponsorship', 'bronze-company', 'customer-cz'],
            'iban' => 'CZ65 0800',
            'swift_bic' => 'GIBACZPX',
            'variable_symbol' => '20270001',
            'html_url' => 'https://app.fakturoid.cz/42',
        ];
    }
}
