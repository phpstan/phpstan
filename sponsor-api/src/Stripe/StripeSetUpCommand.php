<?php declare(strict_types = 1);

namespace App\Stripe;

use App\Vat\VatTreatment;
use Stripe\Exception\InvalidRequestException;
use Stripe\StripeClient;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/** Prices are not here: each subscription and invoice carries its own, from Tier. */
#[AsCommand('app:stripe:set-up', 'Creates the products and the VAT rate in the Stripe account, or updates their names')]
final readonly class StripeSetUpCommand
{
    public function __construct(private StripeClient $stripe, private StripeTaxRateClient $taxRates)
    {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        foreach (StripeCatalog::products() as $id => $name) {
            try {
                $this->stripe->products->create(['id' => $id, 'name' => $name, 'metadata' => StripeCatalog::METADATA]);
            } catch (InvalidRequestException $e) {
                if ($e->getStripeCode() !== 'resource_already_exists') {
                    throw $e;
                }

                $this->stripe->products->update($id, ['name' => $name]);
            }
        }

        $rate = VatTreatment::Czech->rate();
        if ($this->taxRates->find($rate) === null) {
            $this->stripe->taxRates->create([
                'display_name' => 'VAT',
                'percentage' => $rate,
                'inclusive' => false,
                'metadata' => StripeCatalog::METADATA,
            ]);
        }

        $io->success('Stripe is ready.');

        return Command::SUCCESS;
    }
}
