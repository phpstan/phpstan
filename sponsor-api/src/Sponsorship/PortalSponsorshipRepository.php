<?php declare(strict_types = 1);

namespace App\Sponsorship;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;

final readonly class PortalSponsorshipRepository
{
    public function __construct(private Connection $connection)
    {
    }

    public function find(string $id): ?PortalSponsorship
    {
        /** @var array{id: string, sponsor_id: string, tier: ?string, frequency: ?string, net_price: int, status: string, paid_until: ?string, scheduled_tier: ?string, scheduled_frequency: ?string}|false $row */
        $row = $this->connection->fetchAssociative('SELECT * FROM portal_sponsorship WHERE id = ?', [$id]);
        if ($row === false) {
            return null;
        }

        return new PortalSponsorship(
            $row['id'],
            $row['sponsor_id'],
            $this->plan($row['tier'], $row['frequency']),
            $row['net_price'],
            SponsorshipStatus::from($row['status']),
            $row['paid_until'] === null ? null : new DateTimeImmutable($row['paid_until']),
            $this->plan($row['scheduled_tier'], $row['scheduled_frequency']),
        );
    }

    public function save(PortalSponsorship $sponsorship): void
    {
        $row = [
            'id' => $sponsorship->id,
            'sponsor_id' => $sponsorship->sponsorId,
            'tier' => $sponsorship->plan?->tier->value,
            'frequency' => $sponsorship->plan?->frequency->value,
            'net_price' => $sponsorship->netPrice,
            'status' => $sponsorship->status->value,
            'paid_until' => $sponsorship->paidUntil?->format(DATE_ATOM),
            'scheduled_tier' => $sponsorship->scheduledPlan?->tier->value,
            'scheduled_frequency' => $sponsorship->scheduledPlan?->frequency->value,
        ];
        if ($this->connection->update('portal_sponsorship', $row, ['id' => $sponsorship->id]) === 0) {
            $this->connection->insert('portal_sponsorship', $row);
        }
    }

    public function delete(string $id): void
    {
        $this->connection->delete('portal_sponsorship', ['id' => $id]);
    }

    private function plan(?string $tier, ?string $frequency): ?Plan
    {
        return $tier === null || $frequency === null ? null : new Plan(Tier::from($tier), Frequency::from($frequency));
    }
}
