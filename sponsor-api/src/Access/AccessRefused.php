<?php declare(strict_types = 1);

namespace App\Access;

use DomainException;

/** The code or link is wrong, used or too old. Never says which. */
final class AccessRefused extends DomainException
{
}
