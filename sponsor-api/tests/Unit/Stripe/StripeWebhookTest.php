<?php declare(strict_types = 1);

namespace App\Tests\Unit\Stripe;

use App\Sponsorship\EndReason;
use App\Stripe\StripeCatalog;
use App\Stripe\StripeInvoiceChanged;
use App\Stripe\StripeMoneyReturned;
use App\Stripe\StripePaymentChanged;
use App\Stripe\StripeRenewalDrafted;
use App\Stripe\StripeSubscriptionChanged;
use App\Stripe\StripeSubscriptionEnded;
use App\Stripe\StripeWebhook;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Stripe\Event;

#[CoversClass(StripeWebhook::class)]
#[CoversClass(StripeInvoiceChanged::class)]
#[CoversClass(StripeMoneyReturned::class)]
#[CoversClass(StripePaymentChanged::class)]
#[CoversClass(StripeRenewalDrafted::class)]
#[CoversClass(StripeSubscriptionChanged::class)]
#[CoversClass(StripeSubscriptionEnded::class)]
#[UsesClass(StripeCatalog::class)]
final class StripeWebhookTest extends TestCase
{
    private const array OURS = StripeCatalog::METADATA + ['sponsorship_id' => 'sponsorship-1'];

    private const array INVOICE = ['object' => 'invoice', 'id' => 'in_1', 'parent' => null, 'metadata' => [], 'total' => 1];

    private const array SUBSCRIPTION = ['object' => 'subscription', 'id' => 'sub_1', 'cancellation_details' => null, 'metadata' => self::OURS];

    /** @param array<string, mixed> $object */
    #[DataProvider('events')]
    public function testMessage(string $type, array $object, StripeInvoiceChanged | StripeMoneyReturned | StripePaymentChanged | StripeRenewalDrafted | StripeSubscriptionChanged | StripeSubscriptionEnded | null $message): void
    {
        self::assertEquals($message, StripeWebhook::message(Event::constructFrom([
            'object' => 'event',
            'type' => $type,
            'data' => ['object' => $object],
        ])));
    }

    /** @return iterable<string, array{string, array<string, mixed>, StripeInvoiceChanged|StripeMoneyReturned|StripePaymentChanged|StripeRenewalDrafted|StripeSubscriptionChanged|StripeSubscriptionEnded|null}> */
    public static function events(): iterable
    {
        $ofSubscription = ['parent' => ['subscription_details' => ['metadata' => self::OURS]]] + self::INVOICE;
        foreach (['finalized', 'paid', 'payment_failed', 'payment_action_required', 'voided', 'marked_uncollectible'] as $type) {
            yield $type => ['invoice.' . $type, $ofSubscription, new StripeInvoiceChanged('in_1')];
        }

        yield 'renewal drafted' => ['invoice.created', ['billing_reason' => 'subscription_cycle'] + $ofSubscription, new StripeRenewalDrafted('in_1', 'sponsorship-1')];
        yield 'first invoice created' => ['invoice.created', ['billing_reason' => 'subscription_create'] + $ofSubscription, null];
        yield 'renewal of Pro' => ['invoice.created', ['billing_reason' => 'subscription_cycle', 'parent' => null] + self::INVOICE, null];
        yield 'one-time' => ['invoice.paid', ['metadata' => self::OURS] + self::INVOICE, new StripeInvoiceChanged('in_1')];
        yield 'subscription changed' => ['customer.subscription.updated', self::SUBSCRIPTION, new StripeSubscriptionChanged('sub_1', 'sponsorship-1')];
        yield 'cancelled' => ['customer.subscription.deleted', self::SUBSCRIPTION, new StripeSubscriptionEnded('sponsorship-1', EndReason::Cancelled)];
        yield 'not paid' => [
            'customer.subscription.deleted',
            ['cancellation_details' => ['reason' => 'payment_failed']] + self::SUBSCRIPTION,
            new StripeSubscriptionEnded('sponsorship-1', EndReason::NotPaid),
        ];
        yield 'disputed' => [
            'customer.subscription.deleted',
            ['cancellation_details' => ['reason' => 'payment_disputed']] + self::SUBSCRIPTION,
            new StripeSubscriptionEnded('sponsorship-1', EndReason::DisputeLost),
        ];

        yield 'debit sent' => ['payment_intent.processing', ['object' => 'payment_intent', 'id' => 'pi_1'], new StripePaymentChanged('pi_1')];
        foreach (['refund.created', 'refund.updated', 'refund.failed'] as $type) {
            yield $type => [$type, ['object' => 'refund', 'id' => 're_1', 'payment_intent' => 'pi_1'], new StripeMoneyReturned('pi_1')];
        }

        foreach (['charge.dispute.created', 'charge.dispute.closed'] as $type) {
            yield $type => [$type, ['object' => 'dispute', 'id' => 'dp_1', 'payment_intent' => ['object' => 'payment_intent', 'id' => 'pi_1']], new StripeMoneyReturned('pi_1')];
        }

        yield 'refund without a payment' => ['refund.created', ['object' => 'refund', 'id' => 're_1', 'payment_intent' => null], null];

        yield 'not subscribed to' => ['invoice.updated', $ofSubscription, null];
        yield 'nothing to pay' => ['invoice.paid', ['total' => 0] + $ofSubscription, null];
        yield 'invoice of Pro' => ['invoice.paid', ['parent' => ['subscription_details' => ['metadata' => []]]] + self::INVOICE, null];
        yield 'subscription of Pro' => ['customer.subscription.deleted', ['metadata' => ['app' => 'pro']] + self::SUBSCRIPTION, null];
        yield 'something else' => ['customer.subscription.updated', ['object' => 'customer', 'metadata' => self::OURS], null];
    }
}
