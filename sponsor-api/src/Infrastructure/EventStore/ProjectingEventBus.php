<?php declare(strict_types = 1);

namespace App\Infrastructure\EventStore;

use App\Infrastructure\Projection\Projector;
use Patchlevel\EventSourcing\EventBus\EventBus;
use Patchlevel\EventSourcing\Message\Message;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * Updates the projections in the transaction that saves the events.
 *
 * patchlevel's DefaultEventBus queues messages and keeps the rest of the queue when a listener throws. The next request
 * on the same Lambda instance would then project events that were rolled back.
 */
final readonly class ProjectingEventBus implements EventBus
{
    /** @param iterable<Projector> $projectors */
    public function __construct(#[AutowireIterator(Projector::class)] private iterable $projectors)
    {
    }

    public function dispatch(Message ...$messages): void
    {
        foreach ($messages as $message) {
            foreach ($this->projectors as $projector) {
                $projector->project($message);
            }
        }
    }
}
