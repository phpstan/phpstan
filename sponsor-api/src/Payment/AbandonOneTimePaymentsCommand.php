<?php declare(strict_types = 1);

namespace App\Payment;

use App\Sponsorship\PortalSponsorshipRepository;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Messenger\MessageBusInterface;

#[AsCommand('app:one-time-payments:abandon', 'Voids the invoices of one-time sponsorships that nobody has paid for a day; run it every day')]
final readonly class AbandonOneTimePaymentsCommand
{
    public function __construct(private PortalSponsorshipRepository $sponsorships, private MessageBusInterface $bus, private ClockInterface $clock)
    {
    }

    public function __invoke(): int
    {
        foreach ($this->sponsorships->findUnpaidOneTime($this->clock->now()->modify('-1 day')) as $sponsorship) {
            $this->bus->dispatch($sponsorship->abandonment());
        }

        return Command::SUCCESS;
    }
}
