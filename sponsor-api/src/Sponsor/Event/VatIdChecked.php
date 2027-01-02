<?php declare(strict_types = 1);

namespace App\Sponsor\Event;

use App\Sponsor\PersonalDataId;
use DateTimeImmutable;
use Patchlevel\EventSourcing\Attribute\Event;

/** VIES answered whether the VAT ID in these details is registered. */
#[Event('sponsor.vat_id_checked')]
final readonly class VatIdChecked
{
    public function __construct(
        public PersonalDataId $detailsId,
        public bool $registered,
        public DateTimeImmutable $checkedAt,
        public ?string $consultationNumber,
    )
    {
    }
}
