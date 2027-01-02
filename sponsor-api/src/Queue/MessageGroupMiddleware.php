<?php declare(strict_types = 1);

namespace App\Queue;

use Ramsey\Uuid\Uuid;
use Symfony\Component\Messenger\Bridge\AmazonSqs\Transport\AmazonSqsFifoStamp;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\StackInterface;
use Symfony\Component\Messenger\Stamp\ReceivedStamp;

final readonly class MessageGroupMiddleware implements MiddlewareInterface
{
    public function handle(Envelope $envelope, StackInterface $stack): Envelope
    {
        if ($envelope->last(ReceivedStamp::class) === null) {
            // SQS drops a message with the ID of another one from the last five minutes. By default the ID is made of the
            // content, and the second of two equal messages may be about a newer change.
            $envelope = $envelope->with(new AmazonSqsFifoStamp(MessageGroup::of($envelope->getMessage()), Uuid::uuid4()->toString()));
        }

        return $stack->next()->handle($envelope, $stack);
    }
}
