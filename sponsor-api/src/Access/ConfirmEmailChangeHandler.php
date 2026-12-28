<?php declare(strict_types = 1);

namespace App\Access;

use App\Infrastructure\Database\Transaction;
use App\Sponsor\PersonalDataId;
use App\Sponsor\PersonalDataRepository;
use App\Sponsor\Sponsor;
use App\Sponsor\SponsorRefused;
use App\Stripe\StripeSignupClient;
use Patchlevel\EventSourcing\Repository\Repository;
use Patchlevel\EventSourcing\Repository\RepositoryManager;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\MessageBusInterface;

final readonly class ConfirmEmailChangeHandler
{
    /** @var Repository<Sponsor> */
    private Repository $sponsors;

    public function __construct(
        RepositoryManager $repositories,
        private Transaction $transaction,
        private AccountRepository $accounts,
        private PersonalDataRepository $personalData,
        private StripeSignupClient $stripe,
        private MessageBusInterface $bus,
        private ClockInterface $clock,
    )
    {
        $this->sponsors = $repositories->get(Sponsor::class);
    }

    public function handle(Token $link): void
    {
        $sponsorId = $link->sponsorId;
        if (!$this->sponsors->has($sponsorId)) {
            throw new SponsorRefused('The link is no longer valid.');
        }

        $oldId = $this->sponsors->load($sponsorId)->detailsId();
        $newId = PersonalDataId::generate();
        $now = $this->clock->now();
        $this->transaction->run(function () use ($link, $sponsorId, $newId, $now): void {
            $sponsor = $this->sponsors->load($sponsorId);
            $email = $this->personalData->billingDetails($sponsor->requestedEmailId($link->hash(), $now))->email;
            // the other details may have changed since the link was sent
            $this->personalData->addBillingDetails($newId, $sponsorId, $this->personalData->billingDetails($sponsor->detailsId())->withEmail($email));
            $sponsor->confirmEmailChange($link->hash(), $newId, $now);
            $this->sponsors->save($sponsor);
            if ($this->accounts->find($email)?->toString() !== $sponsorId->toString()) {
                throw new SponsorRefused('Somebody else has registered the address in the meantime.');
            }
        });

        $customerId = $this->sponsors->load($sponsorId)->stripeCustomerId();
        if ($customerId !== null) {
            $this->stripe->updateCustomer($customerId, $this->personalData->billingDetails($newId));
        }

        $this->bus->dispatch(new SendOldAddressNotice($oldId->toString()));
    }
}
