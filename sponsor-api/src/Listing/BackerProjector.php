<?php declare(strict_types = 1);

namespace App\Listing;

use App\Infrastructure\Projection\Projector;
use App\Listing\Event\ListingNameChanged;
use App\Listing\Event\ListingNameRemoved;
use Patchlevel\EventSourcing\Message\Message;

final readonly class BackerProjector implements Projector
{
    private const string STREAM_PREFIX = 'listing-';

    public function __construct(private BackerRepository $backers)
    {
    }

    public function project(Message $message): void
    {
        $event = $message->event();
        if ($event instanceof ListingNameChanged) {
            $this->backers->save($event->sponsorId->toString(), $event->detailsId->toString());
        } elseif ($event instanceof ListingNameRemoved) {
            $this->backers->delete($event->sponsorId->toString());
        }
    }

    public function reset(string $stream): void
    {
        if (str_starts_with($stream, self::STREAM_PREFIX)) {
            $this->backers->delete(substr($stream, strlen(self::STREAM_PREFIX)));
        }
    }
}
