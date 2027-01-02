<?php declare(strict_types = 1);

namespace App\Access;

final readonly class SessionResponse
{
    /** @param bool $isSetUp whether the passkey has been created */
    public function __construct(public bool $isSetUp, public bool $isSignedIn)
    {
    }
}
