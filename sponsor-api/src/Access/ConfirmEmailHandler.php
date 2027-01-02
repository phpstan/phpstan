<?php declare(strict_types = 1);

namespace App\Access;

use App\Infrastructure\Database\Transaction;
use App\Sponsor\BillingDetails;
use App\Sponsor\PersonalDataId;
use App\Sponsor\PersonalDataRepository;
use App\Sponsor\Sponsor;
use App\Sponsor\SponsorId;
use Patchlevel\EventSourcing\Repository\Repository;
use Patchlevel\EventSourcing\Repository\RepositoryManager;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** Creates the account of a sponsor whose address is confirmed, and signs them in. */
final readonly class ConfirmEmailHandler
{
    /** @var Repository<Sponsor> */
    private Repository $sponsors;

    /** @var Repository<Access> */
    private Repository $accesses;

    public function __construct(
        RepositoryManager $repositories,
        private Transaction $transaction,
        private EmailConfirmationRepository $confirmations,
        private AccountRepository $accounts,
        private PersonalDataRepository $personalData,
        private ClockInterface $clock,
        #[Autowire(param: 'kernel.secret')]
        private string $key,
    )
    {
        $this->sponsors = $repositories->get(Sponsor::class);
        $this->accesses = $repositories->get(Access::class);
    }

    public function handle(string $confirmationId, string $code, BillingDetails $billing): Token
    {
        $session = Token::generate(SponsorId::generate());
        $detailsId = PersonalDataId::generate();
        $now = $this->clock->now();
        $isConfirmed = false;
        $this->transaction->run(function () use ($confirmationId, $code, $billing, $session, $detailsId, $now, &$isConfirmed): void {
            $this->confirmations->countAttempt($confirmationId);
            $isConfirmed = $this->confirmations->find($confirmationId)?->isConfirmed($billing, $code, $this->key, $now) === true;
            if (!$isConfirmed) {
                return;
            }

            $this->confirmations->delete($confirmationId);
            $this->personalData->addBillingDetails($detailsId, $session->sponsorId, $billing);
            $this->sponsors->save(Sponsor::register($session->sponsorId, $detailsId, $billing->country));
            $this->accesses->save(Access::open($session->sponsorId, $session->hash(), $now));
            if ($this->accounts->find($billing->email)?->toString() !== $session->sponsorId->toString()) {
                // another tab was faster
                throw new AccessRefused('The address already has an account.');
            }
        });
        if (!$isConfirmed) {
            throw new AccessRefused('The code is not valid.');
        }

        return $session;
    }
}
