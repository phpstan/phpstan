<?php declare(strict_types = 1);

namespace App\Access;

final readonly class SignInPayload
{
    /** @param string $token from the emailed link */
    public function __construct(public string $token)
    {
    }
}
