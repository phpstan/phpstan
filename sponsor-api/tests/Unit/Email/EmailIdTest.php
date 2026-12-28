<?php declare(strict_types = 1);

namespace App\Tests\Unit\Email;

use App\Email\EmailId;
use App\Email\TransferNotice;
use App\Payment\PaymentId;
use App\Sponsorship\SponsorshipId;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(EmailId::class)]
#[CoversClass(PaymentId::class)]
final class EmailIdTest extends TestCase
{
    public function testEachTransferNoticeIsSentOnceForEachInvoice(): void
    {
        self::assertSame('transfer-overdue-fakturoid-42', EmailId::ofTransfer(PaymentId::ofFakturoidInvoice(42), TransferNotice::Overdue)->toString());
    }

    public function testVatNoticeIsSentOnceForEachRenewal(): void
    {
        $id = SponsorshipId::fromString('01941f29-7c00-7000-8000-000000000001');

        self::assertSame(
            'vat-notice-01941f29-7c00-7000-8000-000000000001-2027-02-01',
            EmailId::ofVatNotice($id, new DateTimeImmutable('2027-02-01T12:00:00Z'))->toString(),
        );
    }
}
