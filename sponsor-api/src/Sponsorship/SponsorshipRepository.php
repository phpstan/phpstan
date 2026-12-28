<?php declare(strict_types = 1);

namespace App\Sponsorship;

use App\Infrastructure\Database\Transaction;
use App\Sponsor\SponsorId;
use Closure;
use Patchlevel\EventSourcing\Repository\Repository;
use Patchlevel\EventSourcing\Repository\RepositoryManager;

final readonly class SponsorshipRepository
{
    /** @var Repository<Sponsorship> */
    private Repository $sponsorships;

    public function __construct(RepositoryManager $repositories, private PortalSponsorshipRepository $portal, private Transaction $transaction)
    {
        $this->sponsorships = $repositories->get(Sponsorship::class);
    }

    /** @return SponsorshipId of the monthly or annual sponsorship that the sponsor has now */
    public function findRunning(SponsorId $sponsorId): SponsorshipId
    {
        $running = array_find($this->portal->findBySponsor($sponsorId), static fn (PortalSponsorship $sponsorship) => $sponsorship->isRunningPlan())
            ?? throw new SponsorshipRefused('There is no running sponsorship.');

        return SponsorshipId::fromString($running->id);
    }

    public function has(SponsorshipId $id): bool
    {
        return $this->sponsorships->has($id);
    }

    public function load(SponsorshipId $id): Sponsorship
    {
        return $this->sponsorships->load($id);
    }

    /** @param Closure(Sponsorship): void $change runs again after a conflict */
    public function update(SponsorshipId $id, Closure $change): void
    {
        $this->transaction->run(function () use ($id, $change): void {
            $sponsorship = $this->sponsorships->load($id);
            $change($sponsorship);
            $this->sponsorships->save($sponsorship);
        });
    }
}
