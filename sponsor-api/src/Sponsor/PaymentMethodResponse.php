<?php declare(strict_types = 1);

namespace App\Sponsor;

use App\Payment\PaymentMethodType;

final readonly class PaymentMethodResponse
{
    /** @param string $label such as "Visa ending 4242, expires 04/2028" */
    public function __construct(public PaymentMethodType $type, public string $label)
    {
    }
}
