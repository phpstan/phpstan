<?php declare(strict_types = 1);

namespace App\Tests\Unit\Access;

use App\Access\Access;
use App\Access\AccessRefused;
use App\Access\Event\SignedIn;
use App\Access\Event\SignedOut;
use App\Access\Event\SignInLinkRequested;
use App\Sponsor\SponsorId;
use DateTimeImmutable;
use Patchlevel\EventSourcing\Aggregate\AggregateRoot;
use Patchlevel\EventSourcing\PhpUnit\Test\AggregateRootTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(Access::class)]
#[CoversClass(SignInLinkRequested::class)]
#[CoversClass(SignedIn::class)]
#[CoversClass(SignedOut::class)]
#[UsesClass(SponsorId::class)]
final class AccessTest extends AggregateRootTestCase
{
    /** @return class-string<AggregateRoot> */
    protected function aggregateClass(): string
    {
        return Access::class;
    }

    public function testOpen(): void
    {
        $this
            ->when(static fn () => Access::open(self::id(), 'session-1', self::at('2027-01-01T12:00:00Z')))
            ->then(self::opened());
    }

    public function testRequestLink(): void
    {
        $this
            ->given(self::opened())
            ->when(static fn (Access $access) => $access->requestLink('link-1', self::at('2027-01-05T12:00:00Z')))
            ->then(self::link('link-1'));
    }

    public function testLinkSignsInOnce(): void
    {
        $this
            ->given(self::opened(), self::link('link-1'))
            ->when(static function (Access $access): void {
                $access->signIn('link-1', 'session-2', self::at('2027-01-05T12:14:59Z'));
                self::assertTrue($access->isSignedIn('session-1', self::at('2027-01-05T12:14:59Z')));
                self::assertTrue($access->isSignedIn('session-2', self::at('2027-01-05T12:14:59Z')));

                try {
                    $access->signIn('link-1', 'session-3', self::at('2027-01-05T12:14:59Z'));
                    self::fail('The link worked twice.');
                } catch (AccessRefused) {
                }
            })
            ->then(new SignedIn(self::id(), 'link-1', 'session-2', self::at('2027-02-04T12:14:59Z')));
    }

    /** @param list<object> $given */
    #[DataProvider('invalidLinks')]
    public function testRefusesInvalidLink(array $given, string $now): void
    {
        $this
            ->given(self::opened(), ...$given)
            ->when(static fn (Access $access) => $access->signIn('link-1', 'session-2', self::at($now)))
            ->expectsException(AccessRefused::class);
    }

    /** @return iterable<string, array{list<object>, string}> */
    public static function invalidLinks(): iterable
    {
        yield 'never requested' => [[], '2027-01-05T12:01:00Z'];
        yield 'too old' => [[self::link('link-1')], '2027-01-05T12:15:00Z'];
        yield 'replaced' => [[self::link('link-1'), self::link('link-2')], '2027-01-05T12:01:00Z'];
    }

    public function testSessionExpires(): void
    {
        $this
            ->given(self::opened())
            ->when(static function (Access $access): void {
                self::assertTrue($access->isSignedIn('session-1', self::at('2027-01-31T11:59:59Z')));
                self::assertFalse($access->isSignedIn('session-1', self::at('2027-01-31T12:00:00Z')));
                self::assertFalse($access->isSignedIn('session-2', self::at('2027-01-01T12:00:00Z')));
            })
            ->then();
    }

    public function testSignsOutOfOneSessionOnce(): void
    {
        $this
            ->given(self::opened(), new SignedIn(self::id(), 'link-1', 'session-2', self::at('2027-02-04T12:00:00Z')))
            ->when(static function (Access $access): void {
                $access->signOut('session-1');
                $access->signOut('session-1');
                self::assertFalse($access->isSignedIn('session-1', self::at('2027-01-05T12:00:00Z')));
                self::assertTrue($access->isSignedIn('session-2', self::at('2027-01-05T12:00:00Z')));
            })
            ->then(new SignedOut('session-1'));
    }

    private static function opened(): SignedIn
    {
        return new SignedIn(self::id(), null, 'session-1', self::at('2027-01-31T12:00:00Z'));
    }

    private static function link(string $hash): SignInLinkRequested
    {
        return new SignInLinkRequested($hash, self::at('2027-01-05T12:15:00Z'));
    }

    private static function id(): SponsorId
    {
        return SponsorId::fromString('01941f29-7c00-7000-8000-000000000001');
    }

    private static function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable($time);
    }
}
