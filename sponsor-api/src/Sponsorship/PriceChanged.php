<?php declare(strict_types = 1);

namespace App\Sponsorship;

use RuntimeException;

/** VIES answered differently than when we showed the price, or a new day started. Nobody pays a price they did not see. */
final class PriceChanged extends RuntimeException
{
}
