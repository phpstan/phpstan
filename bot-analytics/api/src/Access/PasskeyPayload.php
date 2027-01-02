<?php declare(strict_types = 1);

namespace App\Access;

final readonly class PasskeyPayload
{
    /** @param string $credential JSON of the browser's PublicKeyCredential */
    public function __construct(public string $challenge, public string $credential)
    {
    }
}
