<?php declare(strict_types = 1);

namespace App\Access;

use App\Access\Event\SignedIn;
use App\Access\Event\SignedOut;
use App\Access\Event\SignInLinkRequested;
use App\Sponsor\SponsorId;
use DateTimeImmutable;
use Patchlevel\EventSourcing\Aggregate\BasicAggregateRoot;
use Patchlevel\EventSourcing\Attribute\Aggregate;
use Patchlevel\EventSourcing\Attribute\Apply;
use Patchlevel\EventSourcing\Attribute\Id;

/** Who may act as the sponsor. Only hashes of links and sessions are recorded. */
#[Aggregate('access')]
final class Access extends BasicAggregateRoot
{
    private const string LINK_LASTS = '+15 minutes';
    public const string SESSION_LASTS = '+30 days';

    #[Id]
    private SponsorId $id;

    private ?SignInLinkRequested $link = null;

    /** @var array<string, DateTimeImmutable> when each session expires, by its hash */
    private array $sessions = [];

    /** The sponsor proved in the form that the address is theirs. */
    public static function open(SponsorId $id, string $sessionHash, DateTimeImmutable $now): self
    {
        $self = new self();
        $self->recordThat(new SignedIn($id, null, $sessionHash, $now->modify(self::SESSION_LASTS)));

        return $self;
    }

    public function requestLink(string $linkHash, DateTimeImmutable $now): void
    {
        $this->recordThat(new SignInLinkRequested($linkHash, $now->modify(self::LINK_LASTS)));
    }

    /** A link works once. */
    public function signIn(string $linkHash, string $sessionHash, DateTimeImmutable $now): void
    {
        if ($this->link === null || !hash_equals($this->link->linkHash, $linkHash) || $now >= $this->link->expiresAt) {
            throw new AccessRefused('The link is no longer valid.');
        }

        $this->recordThat(new SignedIn($this->id, $linkHash, $sessionHash, $now->modify(self::SESSION_LASTS)));
    }

    public function isSignedIn(string $sessionHash, DateTimeImmutable $now): bool
    {
        return isset($this->sessions[$sessionHash]) && $now < $this->sessions[$sessionHash];
    }

    public function signOut(string $sessionHash): void
    {
        if (isset($this->sessions[$sessionHash])) {
            $this->recordThat(new SignedOut($sessionHash));
        }
    }

    #[Apply]
    protected function applyLinkRequested(SignInLinkRequested $event): void
    {
        $this->link = $event;
    }

    #[Apply]
    protected function applySignedIn(SignedIn $event): void
    {
        $this->id = $event->id;
        $this->link = null;
        $this->sessions[$event->sessionHash] = $event->expiresAt;
    }

    #[Apply]
    protected function applySignedOut(SignedOut $event): void
    {
        unset($this->sessions[$event->sessionHash]);
    }
}
