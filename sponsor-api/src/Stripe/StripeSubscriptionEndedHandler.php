<?php declare(strict_types = 1);

namespace App\Stripe;

use App\Email\SendEndingEmail;
use App\Sponsorship\Sponsorship;
use App\Sponsorship\SponsorshipId;
use App\Sponsorship\SponsorshipRepository;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;

#[AsMessageHandler]
final readonly class StripeSubscriptionEndedHandler
{
    public function __construct(private SponsorshipRepository $sponsorships, private MessageBusInterface $bus, private LoggerInterface $logger)
    {
    }

    public function __invoke(StripeSubscriptionEnded $message): void
    {
        $id = SponsorshipId::fromString($message->sponsorshipId);
        if (!$this->sponsorships->has($id)) {
            $this->logger->warning('A Stripe subscription ended for the unknown sponsorship {id}.', ['id' => $id->toString()]);

            return;
        }

        $this->sponsorships->update($id, static function (Sponsorship $sponsorship) use ($message): void {
            $sponsorship->firstPaymentAbandoned();
            $sponsorship->end($message->reason);
        });
        $this->bus->dispatch(new SendEndingEmail($message->sponsorshipId));
    }
}
