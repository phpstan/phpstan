<?php declare(strict_types = 1);

namespace App\Access;

final readonly class RegistrationChallengeResponse
{
    /** @param list<int> $algorithms */
    public function __construct(public string $challenge, public string $domain, public string $user, public array $algorithms)
    {
    }
}
