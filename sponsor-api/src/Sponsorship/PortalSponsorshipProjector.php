<?php declare(strict_types = 1);

namespace App\Sponsorship;

use App\Infrastructure\Projection\Projector;
use Patchlevel\EventSourcing\Message\Message;
use Patchlevel\EventSourcing\Store\Header\RecordedOnHeader;
use Patchlevel\EventSourcing\Store\Header\StreamNameHeader;

final readonly class PortalSponsorshipProjector implements Projector
{
    private const string STREAM_PREFIX = 'sponsorship-';

    public function __construct(private PortalSponsorshipRepository $repository)
    {
    }

    public function project(Message $message): void
    {
        $id = $this->sponsorshipId($message->header(StreamNameHeader::class)->streamName);
        if ($id === null) {
            return;
        }

        $sponsorship = PortalSponsorship::project($this->repository->find($id), $message->event(), $message->header(RecordedOnHeader::class)->recordedOn);
        if ($sponsorship !== null) {
            $this->repository->save($sponsorship);
        }
    }

    public function reset(string $stream): void
    {
        $id = $this->sponsorshipId($stream);
        if ($id !== null) {
            $this->repository->delete($id);
        }
    }

    private function sponsorshipId(string $stream): ?string
    {
        return str_starts_with($stream, self::STREAM_PREFIX) ? substr($stream, strlen(self::STREAM_PREFIX)) : null;
    }
}
