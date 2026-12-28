<?php declare(strict_types = 1);

namespace App\Tests;

use App\Sponsorship\Frequency;
use App\Sponsorship\Plan;
use App\Sponsorship\Tier;

/** The plan of somebody who did not raise the amount. */
final readonly class TestPlan
{
    public static function of(Tier $tier, Frequency $frequency): Plan
    {
        return new Plan($tier, $frequency, $tier->monthlyPrice() * $frequency->months());
    }
}
