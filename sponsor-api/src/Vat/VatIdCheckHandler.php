<?php declare(strict_types = 1);

namespace App\Vat;

use App\Infrastructure\Database\Transaction;
use App\Sponsor\PersonalDataRepository;
use App\Sponsor\Sponsor;
use App\Sponsor\SponsorId;
use DateTimeImmutable;
use Patchlevel\EventSourcing\Repository\Repository;
use Patchlevel\EventSourcing\Repository\RepositoryManager;
use Psr\Clock\ClockInterface;

final readonly class VatIdCheckHandler
{
    /** @var Repository<Sponsor> */
    private Repository $sponsors;

    public function __construct(
        RepositoryManager $repositories,
        private Transaction $transaction,
        private PersonalDataRepository $personalData,
        private ViesClient $vies,
        private ClockInterface $clock,
    )
    {
        $this->sponsors = $repositories->get(Sponsor::class);
    }

    /** @return ?ViesAnswer null when there was nothing to ask, because the payment has no VAT ID to confirm or it is confirmed */
    public function handle(SponsorId $sponsorId, DateTimeImmutable $paymentAt): ?ViesAnswer
    {
        $sponsor = $this->sponsors->load($sponsorId);
        $detailsId = $sponsor->detailsId();
        $billing = $this->personalData->billingDetails($detailsId);
        if ($billing->vatId === null || !VatTreatment::needsVies($billing->country, $billing->vatId) || $sponsor->isVatIdConfirmed($paymentAt)) {
            return null;
        }

        $vies = $this->vies->check(VatId::fromInput($billing->country, $billing->vatId));
        if ($vies->answer !== ViesAnswer::Unavailable) {
            $checkedAt = $this->clock->now();
            $this->transaction->run(function () use ($sponsorId, $detailsId, $vies, $checkedAt): void {
                $sponsor = $this->sponsors->load($sponsorId);
                $sponsor->vatIdChecked($detailsId, $vies->answer === ViesAnswer::Registered, $checkedAt, $vies->consultationNumber);
                $this->sponsors->save($sponsor);
            });
        }

        return $vies->answer;
    }
}
