<?php declare(strict_types = 1);

namespace App\Access;

final readonly class SetupPayload
{
    public function __construct(public string $setupCode)
    {
    }
}
