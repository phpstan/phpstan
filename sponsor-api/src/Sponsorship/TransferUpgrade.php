<?php declare(strict_types = 1);

namespace App\Sponsorship;

use App\Vat\Price;
use App\Vat\VatTreatment;
use DateTimeImmutable;
use DateTimeZone;
use UnexpectedValueException;

/** An upgrade of a sponsorship paid by bank transfer. Stripe is not there to calculate it, so we do it the same way, by days. */
final readonly class TransferUpgrade
{
    /**
     * @param int $netAmount euro cents: the new tier for the rest of the year, less the same time of the previous one
     * @param int $unused the subtracted part
     */
    private function __construct(public Plan $plan, public int $netAmount, public int $unused, public Period $period)
    {
    }

    public static function of(Plan $from, Plan $to, DateTimeImmutable $now, DateTimeImmutable $paidUntil): self
    {
        $year = new Period($paidUntil->modify('-1 year'), $paidUntil);
        $rest = new Period($year->changeCountsFrom($now), $paidUntil);
        $share = $rest->days() / $year->days();
        $unused = (int) round($from->price() * $share);

        return new self($to, (int) round($to->price() * $share) - $unused, $unused, $rest);
    }

    public function price(VatTreatment $treatment): UpgradePrice
    {
        return new UpgradePrice(Price::of($this->netAmount, $treatment), $this->unused, $this->period->end);
    }

    /** The custom_id of its invoice in Fakturoid. A sponsorship reaches each tier once a year at most, because going down waits for the renewal. */
    public function reference(SponsorshipId $id): string
    {
        return sprintf('%s-%s-%s', $id->toString(), $this->plan->tier->value, $this->period->end->format('Y-m-d'));
    }

    /** The end of the year that an invoice with this reference is for. */
    public static function endIn(string $reference): DateTimeImmutable
    {
        if (preg_match('/-(\d{4}-\d{2}-\d{2})$/D', $reference, $matches) !== 1) {
            throw new UnexpectedValueException('This is not a reference of an upgrade.');
        }

        return new DateTimeImmutable($matches[1], new DateTimeZone('UTC'));
    }
}
