<?php declare(strict_types = 1);

namespace App\Infrastructure\EventStore;

use Patchlevel\EventSourcing\Message\Message;
use Patchlevel\EventSourcing\Repository\MessageDecorator\MessageDecorator;
use Patchlevel\EventSourcing\Store\Header\EventIdHeader;
use Ramsey\Uuid\Uuid;

/** Gives an event its ID before it is saved, so that the event bus sees it too. The store would only write it to the database. */
final readonly class EventIdDecorator implements MessageDecorator
{
    public function __invoke(Message $message): Message
    {
        return $message->withHeader(new EventIdHeader(Uuid::uuid7()->toString()));
    }
}
