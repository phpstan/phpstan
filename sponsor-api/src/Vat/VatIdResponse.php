<?php declare(strict_types = 1);

namespace App\Vat;

final readonly class VatIdResponse
{
    public function __construct(public ViesAnswer $answer)
    {
    }
}
