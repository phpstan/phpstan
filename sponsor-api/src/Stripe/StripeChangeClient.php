<?php declare(strict_types = 1);

namespace App\Stripe;

use App\Sponsorship\Period;
use App\Sponsorship\Plan;
use App\Sponsorship\UpgradePrice;
use App\Vat\VatTreatment;
use DateTimeImmutable;
use RuntimeException;
use Stripe\Exception\CardException;
use Stripe\Invoice;
use Stripe\StripeClient;
use Stripe\Subscription;
use Stripe\TaxRate;

/** Stripe calculates what an upgrade costs: the rest of the period for the new price, less the same time for the old one. */
final readonly class StripeChangeClient
{
    public function __construct(private StripeClient $stripe, private StripeTaxRateClient $taxRates)
    {
    }

    public function upgradePrice(string $subscriptionId, Plan $new, VatTreatment $treatment, DateTimeImmutable $now): UpgradePrice
    {
        return StripeUpgradePrice::fromStripe($this->stripe->invoices->createPreview([
            'subscription' => $subscriptionId,
            'subscription_details' => self::upgradeParameters($this->stripe->subscriptions->retrieve($subscriptionId), $new, $now),
        ]), $treatment);
    }

    /**
     * The subscription changes once this is paid by card. Until then it keeps the old plan, and Stripe gives up after
     * 23 hours. It does not wait for a SEPA debit, so undoUpgrade() has to follow when that fails. We send the debit,
     * because Stripe cancels the subscription when one that it sent by itself fails.
     *
     * @return array{string, string} the ID of the invoice, and the client secret of its payment
     */
    public function upgrade(string $subscriptionId, Plan $new, VatTreatment $treatment, DateTimeImmutable $now, bool $byDebit): array
    {
        $subscription = $this->stripe->subscriptions->retrieve($subscriptionId);
        $this->releaseSchedule($subscription);
        // Stripe does not accept this together with the upgrade
        $rates = $this->taxRates->ids($treatment);
        $this->stripe->subscriptions->update($subscriptionId, [
            'default_tax_rates' => $rates === [] ? null : $rates,
            'metadata' => [StripeCatalog::VAT_TREATMENT => $treatment->value],
        ]);
        $invoice = $this->stripe->subscriptions->update($subscriptionId, self::upgradeParameters($subscription, $new, $now) + [
            'payment_behavior' => $byDebit ? 'default_incomplete' : 'pending_if_incomplete',
            'expand' => ['latest_invoice.confirmation_secret'],
        ])->latest_invoice;
        if (!$invoice instanceof Invoice) {
            throw new RuntimeException('Stripe did not return the invoice of the change.');
        }

        if ($byDebit) {
            try {
                $this->stripe->invoices->pay($invoice->id, ['off_session' => true]);
            } catch (CardException) {
                // the state of the invoice says it
            }
        }

        return [
            $invoice->id,
            $invoice->confirmation_secret->client_secret ?? throw new RuntimeException('Stripe did not return a client secret.'),
        ];
    }

    public function undoUpgrade(string $subscriptionId, Plan $previous): void
    {
        $item = $this->stripe->subscriptions->retrieve($subscriptionId)->items->first() ?? throw new RuntimeException('The subscription is empty.');
        $this->stripe->subscriptions->update($subscriptionId, [
            'items' => [['id' => $item->id] + StripeCatalog::item($previous)],
            'proration_behavior' => 'none',
        ]);
    }

    /**
     * Stops the payment of the last upgrade if it is not finished.
     *
     * @return ?string the ID of its invoice, null when Stripe has not heard about it
     */
    public function stopUpgrade(string $subscriptionId): ?string
    {
        $invoice = $this->stripe->subscriptions->retrieve($subscriptionId, ['expand' => ['latest_invoice']])->latest_invoice;
        if (!$invoice instanceof Invoice || $invoice->billing_reason !== 'subscription_update') {
            return null;
        }

        if ($invoice->status === Invoice::STATUS_OPEN) {
            $this->stripe->invoices->voidInvoice($invoice->id);
        }

        return $invoice->id;
    }

    /** The new plan starts at the renewal. Replaces an earlier schedule. */
    public function schedule(string $subscriptionId, Plan $new): void
    {
        $subscription = $this->stripe->subscriptions->retrieve($subscriptionId);
        $this->releaseSchedule($subscription);
        $schedule = $this->stripe->subscriptionSchedules->create(['from_subscription' => $subscriptionId]);
        $current = $schedule->phases[0];
        $price = $current->items[0]->price;
        // a phase without them would remove the VAT from the subscription
        $vat = ['default_tax_rates' => array_map(static fn (TaxRate $rate) => $rate->id, $subscription->default_tax_rates ?? [])];
        $this->stripe->subscriptionSchedules->update($schedule->id, [
            'end_behavior' => 'release',
            'proration_behavior' => 'none',
            'phases' => [
                [
                    'items' => [['price' => is_string($price) ? $price : $price->id, 'quantity' => 1]],
                    'start_date' => $current->start_date,
                    'end_date' => $current->end_date,
                    'proration_behavior' => 'none',
                ] + $vat,
                [
                    'items' => [StripeCatalog::item($new)],
                    'duration' => ['interval' => 'month', 'interval_count' => $new->frequency->months()],
                    'proration_behavior' => 'none',
                ] + $vat,
            ],
        ]);
    }

    public function unschedule(string $subscriptionId): void
    {
        $this->releaseSchedule($this->stripe->subscriptions->retrieve($subscriptionId));
    }

    private function releaseSchedule(Subscription $subscription): void
    {
        if ($subscription->schedule !== null) {
            $this->stripe->subscriptionSchedules->release(is_string($subscription->schedule) ? $subscription->schedule : $subscription->schedule->id);
        }
    }

    /** @return array{items: array{array{id: string, price_data: array{currency: string, product: string, unit_amount: int, recurring: array{interval: string, interval_count: int}}}}, proration_behavior: string, proration_date: int} */
    private static function upgradeParameters(Subscription $subscription, Plan $new, DateTimeImmutable $now): array
    {
        $item = $subscription->items->first() ?? throw new RuntimeException('The subscription is empty.');
        $period = new Period(new DateTimeImmutable('@' . $item->current_period_start), new DateTimeImmutable('@' . $item->current_period_end));

        return [
            'items' => [['id' => $item->id] + StripeCatalog::item($new)],
            'proration_behavior' => 'always_invoice',
            'proration_date' => $period->changeCountsFrom($now)->getTimestamp(),
        ];
    }
}
