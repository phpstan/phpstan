<?php declare(strict_types = 1);

namespace App\Access;

final readonly class EmailConfirmationResponse
{
    /** @param string $id to be sent back with the code from the email */
    public function __construct(public string $id)
    {
    }
}
