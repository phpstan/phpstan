<?php declare(strict_types = 1);

namespace App\Tests\Unit\Listing;

use App\Listing\Event\ListingNameChanged;
use App\Listing\Event\ListingNameRemoved;
use App\Listing\Event\LogoSubmitted;
use App\Listing\Listing;
use App\Sponsor\PersonalDataId;
use App\Sponsor\SponsorId;
use DateTimeImmutable;
use Patchlevel\EventSourcing\Aggregate\AggregateRoot;
use Patchlevel\EventSourcing\PhpUnit\Test\AggregateRootTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(Listing::class)]
#[CoversClass(ListingNameChanged::class)]
#[CoversClass(ListingNameRemoved::class)]
#[CoversClass(LogoSubmitted::class)]
#[UsesClass(SponsorId::class)]
#[UsesClass(PersonalDataId::class)]
final class ListingTest extends AggregateRootTestCase
{
    /** @return class-string<AggregateRoot> */
    protected function aggregateClass(): string
    {
        return Listing::class;
    }

    public function testStartsWithAName(): void
    {
        $this
            ->when(static function (): Listing {
                $listing = Listing::none();
                self::assertNull($listing->detailsId());
                self::assertNull($listing->logoPath());
                self::assertNull($listing->logoSubmittedAt());
                $listing->changeName(self::id(), self::details(1));

                return $listing;
            })
            ->then(new ListingNameChanged(self::id(), self::details(1)));
    }

    public function testStartsWithALogo(): void
    {
        $this
            ->when(static function (): Listing {
                $listing = Listing::none();
                $listing->submitLogo(self::id(), 'a.svg', self::now());

                return $listing;
            })
            ->then(new LogoSubmitted(self::id(), 'a.svg', self::now()));
    }

    public function testNameChanges(): void
    {
        $this
            ->given(new LogoSubmitted(self::id(), 'a.svg', self::now()), new LogoSubmitted(self::id(), 'b.png', self::now()), new ListingNameChanged(self::id(), self::details(1)))
            ->when(static function (Listing $listing): void {
                self::assertEquals(self::details(1), $listing->detailsId());
                self::assertSame('b.png', $listing->logoPath());
                self::assertEquals(self::now(), $listing->logoSubmittedAt());
                $listing->changeName(self::id(), self::details(2));
                self::assertEquals(self::details(2), $listing->detailsId());
            })
            ->then(new ListingNameChanged(self::id(), self::details(2)));
    }

    public function testNameIsRemovedOnce(): void
    {
        $this
            ->given(new ListingNameChanged(self::id(), self::details(1)))
            ->when(static function (Listing $listing): void {
                $listing->removeName();
                $listing->removeName();
                self::assertNull($listing->detailsId());
            })
            ->then(new ListingNameRemoved(self::id()));
    }

    private static function id(): SponsorId
    {
        return SponsorId::fromString('01941f29-7c00-7000-8000-000000000002');
    }

    private static function details(int $number): PersonalDataId
    {
        return PersonalDataId::fromString('01941f29-7c00-7000-8000-10000000000' . $number);
    }

    private static function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('2027-01-01T12:00:00Z');
    }
}
