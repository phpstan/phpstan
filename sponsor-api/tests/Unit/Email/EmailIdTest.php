<?php declare(strict_types = 1);

namespace App\Tests\Unit\Email;

use App\Email\EmailId;
use App\Email\TransferNotice;
use App\Listing\Logo;
use App\Payment\PaymentId;
use App\Sponsor\PaymentMethod;
use App\Sponsor\SponsorId;
use App\Sponsorship\Ending;
use App\Sponsorship\EndReason;
use App\Sponsorship\Frequency;
use App\Sponsorship\Plan;
use App\Sponsorship\ScheduledChange;
use App\Sponsorship\SponsorshipId;
use App\Sponsorship\Tier;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(EmailId::class)]
#[CoversClass(PaymentId::class)]
#[UsesClass(Ending::class)]
#[UsesClass(Logo::class)]
#[UsesClass(PaymentMethod::class)]
#[UsesClass(Plan::class)]
#[UsesClass(ScheduledChange::class)]
final class EmailIdTest extends TestCase
{
    public function testThanksAreSentOnceForEachInvoice(): void
    {
        self::assertSame('payment-fakturoid-42-43', EmailId::ofPayment(PaymentId::ofFakturoidInvoice(42), 43)->toString());
    }

    public function testDebitIsAnnouncedOnce(): void
    {
        self::assertSame('debit-in_1', EmailId::ofDebit(PaymentId::fromString('in_1'))->toString());
    }

    public function testEachFailedDebitIsReportedOnce(): void
    {
        self::assertSame('payment-failed-in_1-py_1', EmailId::ofFailure(PaymentId::fromString('in_1'), 'py_1')->toString());
        self::assertSame('payment-failed-in_1', EmailId::ofFailure(PaymentId::fromString('in_1'), null)->toString());
    }

    public function testEachCreditNoteIsSentOnce(): void
    {
        self::assertSame('credit-note-re_1', EmailId::ofCreditNote('re_1')->toString());
    }

    public function testEachTransferNoticeIsSentOnceForEachProformaInvoice(): void
    {
        self::assertSame('transfer-overdue-fakturoid-42', EmailId::ofTransfer(PaymentId::ofFakturoidInvoice(42), TransferNotice::Overdue)->toString());
    }

    public function testEveryCancellationAndTheEndAreConfirmedOnce(): void
    {
        $id = SponsorshipId::fromString('01941f29-7c00-7000-8000-000000000001');
        $lastDay = new DateTimeImmutable('2027-02-01T12:00:00Z');

        self::assertSame('ending-01941f29-7c00-7000-8000-000000000001-cancelled-2', EmailId::ofEnding($id, new Ending(Tier::SmallTeam, $lastDay, null, 2))->toString());
        self::assertSame('ending-01941f29-7c00-7000-8000-000000000001-ended', EmailId::ofEnding($id, new Ending(Tier::SmallTeam, $lastDay, EndReason::Cancelled, 2))->toString());
    }

    public function testVatNoticeIsSentOnceForEachRenewal(): void
    {
        $id = SponsorshipId::fromString('01941f29-7c00-7000-8000-000000000001');

        self::assertSame(
            'vat-notice-01941f29-7c00-7000-8000-000000000001-2027-02-01',
            EmailId::ofVatNotice($id, new DateTimeImmutable('2027-02-01T12:00:00Z'))->toString(),
        );
    }

    public function testOneRenewalIsAnnouncedOnce(): void
    {
        $id = SponsorshipId::fromString('01941f29-7c00-7000-8000-000000000001');

        self::assertSame('renewal-01941f29-7c00-7000-8000-000000000001-2027-02-01', EmailId::ofRenewalNotice($id, new DateTimeImmutable('2027-02-01T12:00:00Z'))->toString());
    }

    public function testEveryScheduledChangeIsConfirmedOnce(): void
    {
        $id = SponsorshipId::fromString('01941f29-7c00-7000-8000-000000000001');
        $change = new ScheduledChange(new Plan(Tier::SmallTeam, Frequency::Monthly, 30_00), new DateTimeImmutable('2027-02-01T12:00:00Z'), 2);

        self::assertSame('scheduled-change-01941f29-7c00-7000-8000-000000000001-2', EmailId::ofScheduledChange($id, $change)->toString());
    }

    public function testEveryPaymentMethodIsConfirmedOnce(): void
    {
        self::assertSame('payment-method-pm_1', EmailId::ofPaymentMethod(PaymentMethod::sepaDebit('pm_1', '3000'))->toString());
    }

    public function testWeAreToldOnce(): void
    {
        $id = SponsorshipId::fromString('01941f29-7c00-7000-8000-000000000001');
        $ending = new Ending(Tier::SmallTeam, new DateTimeImmutable('2027-02-01T12:00:00Z'), null, 2);

        self::assertSame('team-new-01941f29-7c00-7000-8000-000000000001', EmailId::ofNewSponsorship($id)->toString());
        self::assertSame('team-ending-01941f29-7c00-7000-8000-000000000001-cancelled-2', EmailId::ofTeamEnding($id, $ending)->toString());
        self::assertSame('team-dispute-dp_1', EmailId::ofDispute('dp_1')->toString());

        $sponsorId = SponsorId::fromString('01941f29-7c00-7000-8000-000000000002');
        $logo = Logo::fromBase64(base64_encode('<svg>'));
        $logoId = 'team-logo-01941f29-7c00-7000-8000-000000000002-' . hash('sha256', '<svg>');
        self::assertSame($logoId . '-0', EmailId::ofLogo($sponsorId, $logo, null)->toString());
        self::assertSame($logoId . '-1798761600', EmailId::ofLogo($sponsorId, $logo, new DateTimeImmutable('2027-01-01T00:00:00Z'))->toString());
    }
}
