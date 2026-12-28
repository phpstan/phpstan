<?php declare(strict_types = 1);

namespace App\Sponsorship;

use RuntimeException;

/** VIES answered differently than when the form showed the price. Nobody pays a price they did not see. */
final class SignupPriceChanged extends RuntimeException
{
}
