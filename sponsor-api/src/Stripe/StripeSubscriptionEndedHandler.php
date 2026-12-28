<?php declare(strict_types = 1);

namespace App\Stripe;

use App\Infrastructure\Database\Transaction;
use App\Sponsorship\Sponsorship;
use App\Sponsorship\SponsorshipId;
use Patchlevel\EventSourcing\Repository\Repository;
use Patchlevel\EventSourcing\Repository\RepositoryManager;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class StripeSubscriptionEndedHandler
{
    /** @var Repository<Sponsorship> */
    private Repository $sponsorships;

    public function __construct(RepositoryManager $repositories, private Transaction $transaction, private LoggerInterface $logger)
    {
        $this->sponsorships = $repositories->get(Sponsorship::class);
    }

    public function __invoke(StripeSubscriptionEnded $message): void
    {
        $id = SponsorshipId::fromString($message->sponsorshipId);
        $this->transaction->run(function () use ($id, $message): void {
            if (!$this->sponsorships->has($id)) {
                $this->logger->warning('A Stripe subscription ended for the unknown sponsorship {id}.', ['id' => $id->toString()]);

                return;
            }

            $sponsorship = $this->sponsorships->load($id);
            $sponsorship->firstPaymentAbandoned();
            $sponsorship->end($message->reason);
            $this->sponsorships->save($sponsorship);
        });
    }
}
