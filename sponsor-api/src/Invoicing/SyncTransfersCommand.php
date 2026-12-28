<?php declare(strict_types = 1);

namespace App\Invoicing;

use App\Sponsorship\PortalSponsorshipRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Messenger\MessageBusInterface;

#[AsCommand('app:transfers:sync', 'Asks Fakturoid about the invoices for bank transfers; run it every day')]
final readonly class SyncTransfersCommand
{
    public function __construct(private PortalSponsorshipRepository $sponsorships, private MessageBusInterface $bus)
    {
    }

    public function __invoke(): int
    {
        foreach ($this->sponsorships->findTransfers() as $sponsorship) {
            $this->bus->dispatch($sponsorship->transferSync());
        }

        return Command::SUCCESS;
    }
}
