<?php declare(strict_types = 1);

namespace App\Sponsorship;

use App\Sponsor\Sponsor;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Messenger\MessageBusInterface;

#[AsCommand('app:renewals:check', 'Confirms the VAT IDs of the sponsorships that renew soon, and announces the renewals; run it every day')]
final readonly class CheckRenewalsCommand
{
    public function __construct(private PortalSponsorshipRepository $sponsorships, private MessageBusInterface $bus, private ClockInterface $clock)
    {
    }

    public function __invoke(): int
    {
        $now = $this->clock->now();
        foreach ($this->sponsorships->findRenewing($now, $now->modify('+' . Sponsor::VAT_ID_CONFIRMATION_LASTS)) as $sponsorship) {
            $this->bus->dispatch($sponsorship->renewalCheck());
        }

        return Command::SUCCESS;
    }
}
