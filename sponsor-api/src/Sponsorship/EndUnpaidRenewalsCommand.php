<?php declare(strict_types = 1);

namespace App\Sponsorship;

use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Messenger\MessageBusInterface;

#[AsCommand('app:renewals:end-unpaid', 'Ends the sponsorships whose renewal has not been paid for 30 days; run it every day')]
final readonly class EndUnpaidRenewalsCommand
{
    public function __construct(private PortalSponsorshipRepository $sponsorships, private MessageBusInterface $bus, private ClockInterface $clock)
    {
    }

    public function __invoke(): int
    {
        foreach ($this->sponsorships->findOverdue($this->clock->now()->modify('-30 days')) as $sponsorship) {
            $this->bus->dispatch($sponsorship->unpaidEnd());
        }

        return Command::SUCCESS;
    }
}
