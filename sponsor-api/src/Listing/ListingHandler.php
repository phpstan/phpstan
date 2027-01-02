<?php declare(strict_types = 1);

namespace App\Listing;

use App\Email\EmailClient;
use App\Email\EmailId;
use App\Email\TeamEmail;
use App\Infrastructure\Database\Transaction;
use App\Sponsor\PersonalDataId;
use App\Sponsor\PersonalDataRepository;
use App\Sponsor\Sponsor;
use App\Sponsor\SponsorId;
use App\Sponsor\SponsorRefused;
use App\Sponsorship\PortalSponsorship;
use App\Sponsorship\PortalSponsorshipRepository;
use Closure;
use League\Flysystem\FilesystemOperator;
use Patchlevel\EventSourcing\Repository\Repository;
use Patchlevel\EventSourcing\Repository\RepositoryManager;
use Psr\Clock\ClockInterface;

final readonly class ListingHandler
{
    /** @var Repository<Listing> */
    private Repository $listings;

    /** @var Repository<Sponsor> */
    private Repository $sponsors;

    public function __construct(
        RepositoryManager $repositories,
        private PersonalDataRepository $personalData,
        private PortalSponsorshipRepository $sponsorships,
        private Transaction $transaction,
        private EmailClient $emails,
        private ClockInterface $clock,
        private FilesystemOperator $logosStorage,
    )
    {
        $this->listings = $repositories->get(Listing::class);
        $this->sponsors = $repositories->get(Sponsor::class);
    }

    public function show(SponsorId $sponsorId): ListingResponse
    {
        $listing = $this->load($sponsorId);

        return new ListingResponse($this->details($listing), $listing->logoSubmittedAt());
    }

    public function changeName(SponsorId $sponsorId, ListingDetails $details): void
    {
        $detailsId = PersonalDataId::generate();
        $this->change($sponsorId, function (Listing $listing) use ($sponsorId, $detailsId, $details): void {
            $this->personalData->addListingDetails($detailsId, $sponsorId, $details);
            $listing->changeName($sponsorId, $detailsId);
        });
    }

    public function removeName(SponsorId $sponsorId): void
    {
        if ($this->listings->has($sponsorId)) {
            $this->change($sponsorId, static fn (Listing $listing) => $listing->removeName());
        }
    }

    /** We place logos by hand, so we get the file by email too. */
    public function submitLogo(SponsorId $sponsorId, Logo $logo): void
    {
        $sponsorship = array_find($this->sponsorships->findBySponsor($sponsorId), static fn (PortalSponsorship $sponsorship) => $sponsorship->includesLogo());
        if ($sponsorship?->plan === null) {
            throw new SponsorRefused('The sponsorship does not include a logo.');
        }

        $listing = $this->load($sponsorId);
        $path = $logo->path($sponsorId);
        if ($path === $listing->logoPath()) {
            return;
        }

        $this->logosStorage->write($path, $logo->content);
        $this->emails->sendOnce(EmailId::ofLogo($sponsorId, $logo, $listing->logoSubmittedAt()), fn () => TeamEmail::logo(
            $this->personalData->billingDetails($this->sponsors->load($sponsorId)->detailsId()),
            $sponsorship->plan->tier,
            $this->details($listing),
            $logo,
        ));
        $this->change($sponsorId, fn (Listing $listing) => $listing->submitLogo($sponsorId, $path, $this->clock->now()));
    }

    /** @return ?string where the latest logo is stored */
    public function logoPath(SponsorId $sponsorId): ?string
    {
        return $this->load($sponsorId)->logoPath();
    }

    /** @param Closure(Listing): void $change */
    private function change(SponsorId $sponsorId, Closure $change): void
    {
        $this->transaction->run(function () use ($sponsorId, $change): void {
            $listing = $this->load($sponsorId);
            $change($listing);
            $this->listings->save($listing);
        });
    }

    private function load(SponsorId $sponsorId): Listing
    {
        return $this->listings->has($sponsorId) ? $this->listings->load($sponsorId) : Listing::none();
    }

    private function details(Listing $listing): ?ListingDetails
    {
        $id = $listing->detailsId();

        return $id === null ? null : $this->personalData->listingDetails($id);
    }
}
