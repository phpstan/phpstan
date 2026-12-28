<?php declare(strict_types = 1);

namespace App\Stripe;

use App\Sponsorship\Tier;

/** The names under which our objects are found in the Stripe account that we share with PHPStan Pro. */
final readonly class StripeCatalog
{
    /** Marks our objects, so that webhooks can tell them from Pro's. */
    public const array METADATA = ['app' => 'phpstan-sponsors'];

    public const string ONE_TIME_PRODUCT = 'sponsorship-one-time';

    public static function product(Tier $tier): string
    {
        return 'sponsorship-' . $tier->value;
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
