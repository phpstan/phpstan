<?php declare(strict_types = 1);

namespace App\Stripe;

use App\Sponsor\Sponsor;
use App\Sponsorship\Sponsorship;
use App\Sponsorship\SponsorshipId;
use App\Vat\VatIdCheckHandler;
use Patchlevel\EventSourcing\Repository\Repository;
use Patchlevel\EventSourcing\Repository\RepositoryManager;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/** Decides the VAT of a renewal again, because the VAT ID or the billing details may have changed since the last payment. */
#[AsMessageHandler]
final readonly class StripeRenewalDraftedHandler
{
    /** @var Repository<Sponsor> */
    private Repository $sponsors;

    /** @var Repository<Sponsorship> */
    private Repository $sponsorships;

    public function __construct(
        RepositoryManager $repositories,
        private VatIdCheckHandler $vatIds,
        private StripeRenewalClient $stripe,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    )
    {
        $this->sponsors = $repositories->get(Sponsor::class);
        $this->sponsorships = $repositories->get(Sponsorship::class);
    }

    public function __invoke(StripeRenewalDrafted $message): void
    {
        $id = SponsorshipId::fromString($message->sponsorshipId);
        if (!$this->sponsorships->has($id)) {
            $this->logger->warning('Stripe is renewing the unknown sponsorship {id}.', ['id' => $id->toString()]);

            return;
        }

        $sponsorId = $this->sponsorships->load($id)->sponsorId();
        $now = $this->clock->now();
        $this->vatIds->handle($sponsorId, $now);
        if (!$this->stripe->setVat($message->invoiceId, $this->sponsors->load($sponsorId)->vatTreatment($now))) {
            $this->logger->error('Invoice {invoice} was finalized before its VAT was checked.', ['invoice' => $message->invoiceId]);
        }

        $this->stripe->collectDebit($message->invoiceId);
    }
}
