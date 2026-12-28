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
}
