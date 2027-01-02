<?php declare(strict_types = 1);

namespace App\Tests\Unit\Queue;

use App\Access\SendSignInLink;
use App\Email\SendEndingEmail;
use App\Invoicing\IssueCreditNote;
use App\Invoicing\IssueInvoice;
use App\Invoicing\SyncTransfer;
use App\Payment\AbandonOneTimePayment;
use App\Payment\GiveUpDebit;
use App\Queue\MessageGroup;
use App\Sponsorship\CheckRenewal;
use App\Sponsorship\EndReason;
use App\Sponsorship\EndUnpaidRenewal;
use App\Stripe\StripeInvoiceChanged;
use App\Stripe\StripeMoneyReturned;
use App\Stripe\StripePaymentChanged;
use App\Stripe\StripeRenewalDrafted;
use App\Stripe\StripeSubscriptionChanged;
use App\Stripe\StripeSubscriptionEnded;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(MessageGroup::class)]
#[UsesClass(AbandonOneTimePayment::class)]
#[UsesClass(CheckRenewal::class)]
#[UsesClass(EndUnpaidRenewal::class)]
#[UsesClass(GiveUpDebit::class)]
#[UsesClass(IssueInvoice::class)]
#[UsesClass(StripeInvoiceChanged::class)]
#[UsesClass(StripeMoneyReturned::class)]
#[UsesClass(StripePaymentChanged::class)]
#[UsesClass(StripeRenewalDrafted::class)]
#[UsesClass(StripeSubscriptionChanged::class)]
#[UsesClass(StripeSubscriptionEnded::class)]
#[UsesClass(SyncTransfer::class)]
final class MessageGroupTest extends TestCase
{
    public function testInvoiceAndCreditNoteOfOnePayment(): void
    {
        self::assertSame(MessageGroup::of(new IssueInvoice('in_1')), MessageGroup::of(new IssueCreditNote('in_1', 're_1')));
        self::assertNotSame(MessageGroup::of(new IssueInvoice('in_1')), MessageGroup::of(new IssueInvoice('in_2')));
    }

    public function testTransfer(): void
    {
        self::assertSame('sponsorship-1', MessageGroup::of(new SyncTransfer('sponsorship-1')));
    }

    #[DataProvider('stripeMessages')]
    public function testStripe(object $message): void
    {
        self::assertSame(MessageGroup::of(new StripeInvoiceChanged('in_1')), MessageGroup::of($message));
    }

    /** @return iterable<string, array{object}> */
    public static function stripeMessages(): iterable
    {
        yield 'another invoice' => [new StripeInvoiceChanged('in_2')];
        yield 'refund' => [new StripeMoneyReturned('pi_1')];
        yield 'debit' => [new StripePaymentChanged('pi_1')];
        yield 'renewal' => [new StripeRenewalDrafted('in_1', 'sponsorship-1')];
        yield 'subscription changed' => [new StripeSubscriptionChanged('sub_1', 'sponsorship-1')];
        yield 'subscription ended' => [new StripeSubscriptionEnded('sponsorship-1', EndReason::Cancelled)];
        yield 'abandoned' => [new AbandonOneTimePayment('sponsorship-1')];
        yield 'debit failed' => [new GiveUpDebit('in_1', 'pi_1')];
        yield 'renewal check' => [new CheckRenewal('sponsorship-1')];
        yield 'unpaid renewal' => [new EndUnpaidRenewal('sponsorship-1')];
    }

    public function testEmailsWaitOnlyForTheirOwnRepetition(): void
    {
        $group = MessageGroup::of(new SendEndingEmail('sponsorship-1'));
        self::assertSame($group, MessageGroup::of(new SendEndingEmail('sponsorship-1')));
        self::assertNotSame($group, MessageGroup::of(new SendEndingEmail('sponsorship-2')));
        self::assertNotSame($group, MessageGroup::of(new SendSignInLink('sponsorship-1', false)));
        // what SQS accepts
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $group);
    }
}
