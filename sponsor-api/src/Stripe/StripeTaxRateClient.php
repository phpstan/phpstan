<?php declare(strict_types = 1);

namespace App\Stripe;

use App\Vat\VatTreatment;
use RuntimeException;
use Stripe\StripeClient;

final readonly class StripeTaxRateClient
{
    public function __construct(private StripeClient $stripe)
    {
    }

    /** @return list<string> the IDs to charge the VAT with, empty without VAT */
    public function ids(VatTreatment $treatment): array
    {
        if ($treatment->rate() === 0) {
            return [];
        }

        return [$this->find($treatment->rate()) ?? throw new RuntimeException('Run app:stripe:set-up first.')];
    }

    public function find(int $rate): ?string
    {
        foreach ($this->stripe->taxRates->all(['active' => true, 'limit' => 100])->autoPagingIterator() as $taxRate) {
            if ($taxRate->percentage === (float) $rate && ($taxRate->metadata['app'] ?? null) === StripeCatalog::METADATA['app']) {
                return $taxRate->id;
            }
        }

        return null;
    }
}
