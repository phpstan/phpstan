<?php declare(strict_types = 1);

namespace App\Listing;

use App\Listing\Event\ListingNameChanged;
use App\Listing\Event\ListingNameRemoved;
use App\Listing\Event\LogoSubmitted;
use App\Sponsor\PersonalDataId;
use App\Sponsor\SponsorId;
use DateTimeImmutable;
use Patchlevel\EventSourcing\Aggregate\BasicAggregateRoot;
use Patchlevel\EventSourcing\Attribute\Aggregate;
use Patchlevel\EventSourcing\Attribute\Apply;
use Patchlevel\EventSourcing\Attribute\Id;

/** How we thank the sponsor in public. Nobody is listed before they say under which name. */
#[Aggregate('listing')]
final class Listing extends BasicAggregateRoot
{
    #[Id]
    private SponsorId $id;

    private ?PersonalDataId $detailsId = null;

    private ?string $logoPath = null;

    private ?DateTimeImmutable $logoSubmittedAt = null;

    /** Of a sponsor who has not asked for anything yet. The first event says whose it is. */
    public static function none(): self
    {
        return new self();
    }

    public function changeName(SponsorId $sponsorId, PersonalDataId $detailsId): void
    {
        $this->recordThat(new ListingNameChanged($sponsorId, $detailsId));
    }

    public function removeName(): void
    {
        if ($this->detailsId !== null) {
            $this->recordThat(new ListingNameRemoved($this->id));
        }
    }

    public function submitLogo(SponsorId $sponsorId, string $path, DateTimeImmutable $now): void
    {
        $this->recordThat(new LogoSubmitted($sponsorId, $path, $now));
    }

    /** The name and the link, in PersonalDataRepository. Null when the sponsor is not listed. */
    public function detailsId(): ?PersonalDataId
    {
        return $this->detailsId;
    }

    /** Where the latest logo is stored. */
    public function logoPath(): ?string
    {
        return $this->logoPath;
    }

    /** When we got the latest logo. */
    public function logoSubmittedAt(): ?DateTimeImmutable
    {
        return $this->logoSubmittedAt;
    }

    #[Apply]
    protected function applyNameChanged(ListingNameChanged $event): void
    {
        $this->id = $event->sponsorId;
        $this->detailsId = $event->detailsId;
    }

    #[Apply(ListingNameRemoved::class)]
    protected function applyNameRemoved(): void
    {
        $this->detailsId = null;
    }

    #[Apply]
    protected function applyLogoSubmitted(LogoSubmitted $event): void
    {
        $this->id = $event->sponsorId;
        $this->logoPath = $event->path;
        $this->logoSubmittedAt = $event->at;
    }
}
