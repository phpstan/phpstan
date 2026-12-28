<?php declare(strict_types = 1);

namespace App\Access;

use App\Sponsor\BillingDetails;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class ConfirmEmailPayload
{
    public function __construct(public string $code, #[Assert\Valid] public BillingDetails $billing)
    {
    }
}
