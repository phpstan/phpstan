<?php declare(strict_types = 1);

namespace App\Sponsorship;

use App\Sponsor\SponsorId;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Ramsey\Uuid\Uuid;

/** @phpstan-type Row array{id: string, sponsor_id: string, tier: ?string, frequency: ?string, net_price: int, status: string, paid_until: ?string, scheduled_tier: ?string, scheduled_frequency: ?string, scheduled_price: ?int, collection: ?string, is_debit_sent: ?bool, requested_tier: ?string, requested_frequency: ?string, requested_price: ?int, ended_on: ?string} */
final readonly class PortalSponsorshipRepository
{
    public function __construct(private Connection $connection)
    {
    }

    public function find(string $id): ?PortalSponsorship
    {
        /** @var Row|false $row */
        $row = $this->connection->fetchAssociative('SELECT * FROM portal_sponsorship WHERE id = ?', [$id]);
        return $row === false ? null : $this->hydrate($row);
    }

    /** @return list<PortalSponsorship> the oldest first */
    public function findBySponsor(SponsorId $sponsorId): array
    {
        /** @var list<Row> $rows */
        $rows = $this->connection->fetchAllAssociative('SELECT * FROM portal_sponsorship WHERE sponsor_id = ? ORDER BY id', [$sponsorId->toString()]);

        return array_map($this->hydrate(...), $rows);
    }

    public function hasRunningPlan(SponsorId $sponsorId): bool
    {
        return array_any($this->findBySponsor($sponsorId), static fn (PortalSponsorship $sponsorship) => $sponsorship->isRunningPlan());
    }

    /** @return list<PortalSponsorship> the active sponsorships whose next payment is in this time */
    public function findRenewing(DateTimeImmutable $after, DateTimeImmutable $until): array
    {
        /** @var list<Row> $rows */
        $rows = $this->connection->fetchAllAssociative(
            'SELECT * FROM portal_sponsorship WHERE status = ? AND paid_until > ? AND paid_until <= ?',
            [SponsorshipStatus::Active->value, $after->format(DATE_ATOM), $until->format(DATE_ATOM)],
        );

        return array_map($this->hydrate(...), $rows);
    }

    /** @return list<PortalSponsorship> the one-time sponsorships that started before this time and are not paid */
    public function findUnpaidOneTime(DateTimeImmutable $before): array
    {
        /** @var list<Row> $rows */
        $rows = $this->connection->fetchAllAssociative(
            // the IDs start with the time
            'SELECT * FROM portal_sponsorship WHERE status = ? AND frequency IS NULL AND id < ?',
            [SponsorshipStatus::Started->value, Uuid::uuid7($before)->toString()],
        );

        return array_map($this->hydrate(...), $rows);
    }

    /** @return list<PortalSponsorship> the ones whose renewal by Stripe was due before this time and is not paid */
    public function findOverdue(DateTimeImmutable $before): array
    {
        /** @var list<Row> $rows */
        $rows = $this->connection->fetchAllAssociative(
            'SELECT * FROM portal_sponsorship WHERE status = ? AND collection = ? AND paid_until < ?',
            [SponsorshipStatus::Overdue->value, Collection::Stripe->value, $before->format(DATE_ATOM)],
        );

        return array_map($this->hydrate(...), $rows);
    }

    /** @return list<PortalSponsorship> the running sponsorships paid by bank transfer */
    public function findTransfers(): array
    {
        /** @var list<Row> $rows */
        $rows = $this->connection->fetchAllAssociative('SELECT * FROM portal_sponsorship WHERE collection = ?', [Collection::BankTransfer->value]);

        return array_values(array_filter(
            array_map($this->hydrate(...), $rows),
            static fn (PortalSponsorship $sponsorship) => $sponsorship->isRunningPlan(),
        ));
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
            'scheduled_price' => $sponsorship->scheduledPlan?->price,
            'collection' => $sponsorship->collection?->value,
            'is_debit_sent' => $sponsorship->isDebitSent ? 'true' : 'false',
            'requested_tier' => $sponsorship->requestedPlan?->tier->value,
            'requested_frequency' => $sponsorship->requestedPlan?->frequency->value,
            'requested_price' => $sponsorship->requestedPlan?->price,
            'ended_on' => $sponsorship->endedOn?->format(DATE_ATOM),
        ];
        if ($this->connection->update('portal_sponsorship', $row, ['id' => $sponsorship->id]) === 0) {
            $this->connection->insert('portal_sponsorship', $row);
        }
    }

    public function delete(string $id): void
    {
        $this->connection->delete('portal_sponsorship', ['id' => $id]);
    }

    /** @param Row $row */
    private function hydrate(array $row): PortalSponsorship
    {
        return new PortalSponsorship(
            $row['id'],
            $row['sponsor_id'],
            $this->plan($row['tier'], $row['frequency'], $row['net_price']),
            $row['net_price'],
            SponsorshipStatus::from($row['status']),
            $row['paid_until'] === null ? null : new DateTimeImmutable($row['paid_until']),
            $this->plan($row['scheduled_tier'], $row['scheduled_frequency'], $row['scheduled_price']),
            $row['collection'] === null ? null : Collection::from($row['collection']),
            $row['is_debit_sent'] === true,
            $this->plan($row['requested_tier'], $row['requested_frequency'], $row['requested_price']),
            $row['ended_on'] === null ? null : new DateTimeImmutable($row['ended_on']),
        );
    }

    private function plan(?string $tier, ?string $frequency, ?int $price): ?Plan
    {
        return $tier === null || $frequency === null || $price === null ? null : new Plan(Tier::from($tier), Frequency::from($frequency), $price);
    }
}
