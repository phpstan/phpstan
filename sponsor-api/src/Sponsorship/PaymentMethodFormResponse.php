<?php declare(strict_types = 1);

namespace App\Sponsorship;

final readonly class PaymentMethodFormResponse
{
    /**
     * @param string $clientSecret with which the browser saves the card in Stripe
     * @param ?int $due euro cents of the unpaid renewal that the new card will pay
     */
    public function __construct(public string $clientSecret, public ?int $due)
    {
    }
}
