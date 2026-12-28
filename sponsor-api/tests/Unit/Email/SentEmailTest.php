<?php declare(strict_types = 1);

namespace App\Tests\Unit\Email;

use App\Email\EmailId;
use App\Email\Event\EmailSent;
use App\Email\SentEmail;
use App\Payment\PaymentId;
use Patchlevel\EventSourcing\Aggregate\AggregateRoot;
use Patchlevel\EventSourcing\PhpUnit\Test\AggregateRootTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(SentEmail::class)]
#[CoversClass(EmailId::class)]
#[CoversClass(EmailSent::class)]
final class SentEmailTest extends AggregateRootTestCase
{
    /** @return class-string<AggregateRoot> */
    protected function aggregateClass(): string
    {
        return SentEmail::class;
    }

    public function testSent(): void
    {
        $this
            ->when(static fn () => SentEmail::sent(EmailId::ofPayment(PaymentId::fromString('in_1'), 42), 'message-1'))
            ->then(new EmailSent(EmailId::fromString('payment-in_1-42'), 'message-1'));
    }
}
