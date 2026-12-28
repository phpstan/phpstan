<?php declare(strict_types = 1);

namespace App\Tests\Unit\Stripe;

use App\Sponsorship\Tier;
use App\Stripe\StripeCatalog;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(StripeCatalog::class)]
#[CoversClass(Tier::class)]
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
}
