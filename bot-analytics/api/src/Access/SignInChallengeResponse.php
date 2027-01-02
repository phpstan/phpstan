<?php declare(strict_types = 1);

namespace App\Access;

final readonly class SignInChallengeResponse
{
    public function __construct(public string $challenge, public string $domain)
    {
    }
}
