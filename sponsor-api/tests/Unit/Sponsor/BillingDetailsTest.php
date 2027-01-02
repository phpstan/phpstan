<?php declare(strict_types = 1);

namespace App\Tests\Unit\Sponsor;

use App\Sponsor\BillingDetails;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(BillingDetails::class)]
final class BillingDetailsTest extends TestCase
{
    public function testEquals(): void
    {
        $details = new BillingDetails('A', 'a@example.com', 'Street 1', 'City', '10115', 'DE', null);

        self::assertTrue($details->equals(new BillingDetails('A', 'a@example.com', 'Street 1', 'City', '10115', 'DE', null)));
        self::assertFalse($details->equals(new BillingDetails('A', 'a@example.com', 'Street 2', 'City', '10115', 'DE', null)));
        self::assertFalse($details->equals(new BillingDetails('A', 'a@example.com', 'Street 1', 'City', '10115', 'DE', '')));
    }

    public function testWithEmail(): void
    {
        self::assertEquals(
            new BillingDetails('A', 'b@example.com', 'Street 1', 'City', '10115', 'DE', 'DE1'),
            new BillingDetails('A', 'a@example.com', 'Street 1', 'City', '10115', 'DE', 'DE1')->withEmail('b@example.com'),
        );
    }

    public function testIsTaxedLike(): void
    {
        $details = new BillingDetails('A', 'a@example.com', 'Street 1', 'City', '10115', 'DE', 'DE1');

        self::assertTrue($details->isTaxedLike(new BillingDetails('B', 'b@example.com', 'Street 2', 'Town', '10116', 'DE', 'DE1')));
        self::assertFalse($details->isTaxedLike(new BillingDetails('A', 'a@example.com', 'Street 1', 'City', '10115', 'DE', null)));
        self::assertFalse($details->isTaxedLike(new BillingDetails('A', 'a@example.com', 'Street 1', 'City', '10115', 'AT', 'DE1')));
    }
}
