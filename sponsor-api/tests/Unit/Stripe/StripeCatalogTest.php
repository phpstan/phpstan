<?php declare(strict_types = 1);

namespace App\Tests\Unit\Stripe;

use App\Sponsorship\Frequency;
use App\Sponsorship\Initiator;
use App\Sponsorship\Plan;
use App\Sponsorship\Tier;
use App\Stripe\StripeCatalog;
use App\Tests\TestPlan;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Stripe\Invoice;
use Stripe\Subscription;

#[CoversClass(StripeCatalog::class)]
#[CoversClass(Tier::class)]
#[UsesClass(Frequency::class)]
#[UsesClass(Plan::class)]
final class StripeCatalogTest extends TestCase
{
    /** Subscriptions in Stripe point to these IDs, so they must never change. */
    public function testProducts(): void
    {
        self::assertSame([
            'sponsorship-one-time' => 'One-time PHPStan Sponsorship',
            'sponsorship-individual-developer' => 'PHPStan Sponsorship: Individual Developer',
            'sponsorship-small-team' => 'PHPStan Sponsorship: Small Team',
            'sponsorship-bronze-company' => 'PHPStan Sponsorship: Bronze Company Sponsor',
            'sponsorship-silver-company' => 'PHPStan Sponsorship: Silver Company Sponsor',
            'sponsorship-gold-company' => 'PHPStan Sponsorship: Gold Company Sponsor',
        ], StripeCatalog::products());
    }

    public function testMetadataOfAnInvoice(): void
    {
        $subscription = StripeCatalog::METADATA + ['sponsorship_id' => '1', 'vat_treatment' => 'reverse-charge'];
        $ofSubscription = Invoice::constructFrom([
            'parent' => ['subscription_details' => ['metadata' => $subscription]],
            'metadata' => ['vat_treatment' => 'eu'],
        ]);
        $oneTime = Invoice::constructFrom(['parent' => null, 'metadata' => ['app' => 'pro']]);
        $empty = Invoice::constructFrom(['parent' => null, 'metadata' => null]);

        self::assertEquals(StripeCatalog::METADATA + ['sponsorship_id' => '1', 'vat_treatment' => 'eu'], StripeCatalog::invoiceMetadata($ofSubscription));
        self::assertSame(['app' => 'pro'], StripeCatalog::invoiceMetadata($oneTime));
        self::assertSame([], StripeCatalog::invoiceMetadata($empty));
    }

    public function testOnlyOurObjectsAreOurs(): void
    {
        self::assertTrue(StripeCatalog::isOurs(['app' => 'phpstan-sponsors', 'sponsorship_id' => '1']));
        self::assertFalse(StripeCatalog::isOurs(['app' => 'pro']));
        self::assertFalse(StripeCatalog::isOurs([]));
    }

    /** @param array<string, string> $metadata */
    #[TestWith([null, ['cancelled_by' => 'sponsor'], null])]
    #[TestWith([1801440000, ['cancelled_by' => 'sponsor'], Initiator::Sponsor])]
    #[TestWith([1801440000, [], Initiator::PHPStan])]
    public function testCancelledBy(?int $cancelAt, array $metadata, ?Initiator $cancelledBy): void
    {
        self::assertSame($cancelledBy, StripeCatalog::cancelledBy(Subscription::constructFrom(['cancel_at' => $cancelAt, 'metadata' => $metadata])));
    }

    public function testItem(): void
    {
        self::assertSame(['price_data' => [
            'currency' => 'eur',
            'product' => 'sponsorship-small-team',
            'unit_amount' => 360_00,
            'recurring' => ['interval' => 'month', 'interval_count' => 12],
        ]], StripeCatalog::item(TestPlan::of(Tier::SmallTeam, Frequency::Annual)));
    }

    public function testTierOfAProduct(): void
    {
        self::assertNull(StripeCatalog::tier(StripeCatalog::ONE_TIME_PRODUCT));
        foreach (Tier::cases() as $tier) {
            self::assertSame($tier, StripeCatalog::tier(StripeCatalog::product($tier)));
        }
    }
}
