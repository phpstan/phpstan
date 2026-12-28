<?php declare(strict_types = 1);

namespace App\Sponsorship;

enum Tier: string
{
    case IndividualDeveloper = 'individual-developer';
    case SmallTeam = 'small-team';
    case BronzeCompany = 'bronze-company';
    case SilverCompany = 'silver-company';
    case GoldCompany = 'gold-company';

    public function label(): string
    {
        return match ($this) {
            self::IndividualDeveloper => 'Individual Developer',
            self::SmallTeam => 'Small Team',
            self::BronzeCompany => 'Bronze Company Sponsor',
            self::SilverCompany => 'Silver Company Sponsor',
            self::GoldCompany => 'Gold Company Sponsor',
        };
    }

    /** The lowest price, in euro cents without VAT. The sponsor may choose a higher one, up to the next tier. */
    public function monthlyPrice(): int
    {
        return match ($this) {
            self::IndividualDeveloper => 5_00,
            self::SmallTeam => 30_00,
            self::BronzeCompany => 100_00,
            self::SilverCompany => 300_00,
            self::GoldCompany => 500_00,
        };
    }

    /** In the README and on the homepage. */
    public function includesLogo(): bool
    {
        return $this->monthlyPrice() >= self::BronzeCompany->monthlyPrice();
    }

    public function next(): ?self
    {
        return array_find(self::cases(), fn (self $tier) => $tier->monthlyPrice() > $this->monthlyPrice());
    }
}
