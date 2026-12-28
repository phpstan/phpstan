<?php declare(strict_types = 1);

namespace App\Sponsorship;

final readonly class SignupFormResponse
{
    /**
     * @param ?string $country guessed from the IP address
     * @param ?SignupFormAccountResponse $account of a visitor who is signed in
     */
    public function __construct(public ?string $country, public ?SignupFormAccountResponse $account, public string $stripePublishableKey)
    {
    }
}
