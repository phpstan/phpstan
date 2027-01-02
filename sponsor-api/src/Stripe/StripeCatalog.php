<?php declare(strict_types = 1);

namespace App\Stripe;

use App\Sponsorship\Frequency;
use App\Sponsorship\Initiator;
use App\Sponsorship\Plan;
use App\Sponsorship\Tier;
use Stripe\Invoice;
use Stripe\Price;
use Stripe\StripeObject;
use Stripe\Subscription;

/** The names under which our objects are found in the Stripe account that we share with PHPStan Pro. */
final readonly class StripeCatalog
{
    /** Marks our objects, so that webhooks can tell them from Pro's. */
    public const array METADATA = ['app' => 'phpstan-sponsors'];

    public const string SPONSORSHIP_ID = 'sponsorship_id';

    /** The VatTreatment that the tax rates on the subscription or invoice come from. */
    public const string VAT_TREATMENT = 'vat_treatment';

    /** Set when the sponsor cancels in the portal, because Stripe tells us before we have recorded it. */
    public const string CANCELLED_BY = 'cancelled_by';

    public const string ONE_TIME_PRODUCT = 'sponsorship-one-time';

    public static function product(Tier $tier): string
    {
        return 'sponsorship-' . $tier->value;
    }

    /** @return array{price_data: array{currency: string, product: string, unit_amount: int, recurring: array{interval: string, interval_count: int}}} */
    public static function item(Plan $plan): array
    {
        return ['price_data' => [
            'currency' => 'eur',
            'product' => self::product($plan->tier),
            'unit_amount' => $plan->price,
            'recurring' => ['interval' => 'month', 'interval_count' => $plan->frequency->months()],
        ]];
    }

    /** @return ?Tier null for the one-time product */
    public static function tier(string $product): ?Tier
    {
        return $product === self::ONE_TIME_PRODUCT ? null : Tier::from(str_replace('sponsorship-', '', $product));
    }

    /** @return ?Plan null when we gave it a price in the Dashboard that no plan has */
    public static function plan(Price $price): ?Plan
    {
        $product = is_string($price->product) ? $price->product : $price->product->id;
        $tier = Tier::tryFrom(str_replace('sponsorship-', '', $product));
        $frequency = match ([$price->recurring?->interval_count, $price->recurring?->interval]) {
            [1, 'month'] => Frequency::Monthly,
            [12, 'month'], [1, 'year'] => Frequency::Annual,
            default => null,
        };

        return $tier === null || $frequency === null || $price->unit_amount === null ? null : new Plan($tier, $frequency, $price->unit_amount);
    }

    /** @param array<string, string> $metadata */
    public static function isOurs(array $metadata): bool
    {
        return ($metadata['app'] ?? null) === self::METADATA['app'];
    }

    /** @return ?Initiator null when the subscription will be renewed */
    public static function cancelledBy(Subscription $subscription): ?Initiator
    {
        // cancel_at_period_end sets it too
        return $subscription->cancel_at === null
            ? null
            : Initiator::tryFrom(self::metadata($subscription->metadata)[self::CANCELLED_BY] ?? '') ?? Initiator::PHPStan;
    }

    /** @return array<string, string> its own, and what the subscription said when the invoice was created */
    public static function invoiceMetadata(Invoice $invoice): array
    {
        return self::metadata($invoice->metadata) + self::metadata($invoice->parent->subscription_details->metadata ?? null);
    }

    /** @return array<string, string> */
    public static function metadata(?StripeObject $metadata): array
    {
        /** @var array<string, string> $values */
        $values = $metadata?->toArray() ?? [];

        return $values;
    }

    /** @return non-empty-array<string, string> product ID => the name on the Stripe invoice */
    public static function products(): array
    {
        $products = [self::ONE_TIME_PRODUCT => 'One-time PHPStan Sponsorship'];
        foreach (Tier::cases() as $tier) {
            $products[self::product($tier)] = 'PHPStan Sponsorship: ' . $tier->label();
        }

        return $products;
    }
}
