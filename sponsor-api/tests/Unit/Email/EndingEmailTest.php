<?php declare(strict_types = 1);

namespace App\Tests\Unit\Email;

use App\Email\EndingEmail;
use App\Sponsor\BillingDetails;
use App\Sponsorship\Ending;
use App\Sponsorship\EndReason;
use App\Sponsorship\Tier;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\Attributes\UsesNamespace;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mime\Address;

#[CoversClass(EndingEmail::class)]
#[UsesNamespace('App')]
final class EndingEmailTest extends TestCase
{
    /** @param array<string, string> $rows */
    #[TestWith([null, 'Your PHPStan sponsorship is cancelled', false, false, false, ['Sponsorship' => 'Small Team', 'Ends on' => 'February 1st, 2027']])]
    #[TestWith([EndReason::Cancelled, 'Your PHPStan sponsorship has ended', true, false, false, ['Sponsorship' => 'Small Team']])]
    #[TestWith([EndReason::NotPaid, 'Your PHPStan sponsorship has ended', true, true, false, ['Sponsorship' => 'Small Team']])]
    #[TestWith([EndReason::DisputeLost, 'Your PHPStan sponsorship has ended', true, false, true, ['Sponsorship' => 'Small Team']])]
    public function testCreate(?EndReason $reason, string $title, bool $hasEnded, bool $isUnpaid, bool $isReturned, array $rows): void
    {
        $email = EndingEmail::create(
            new BillingDetails('Beispiel GmbH', 'billing@example.com', 'Hauptstraße 1', 'Berlin', '10115', 'DE', null),
            new Ending(Tier::SmallTeam, new DateTimeImmutable('2027-02-01T12:00:00Z'), $reason, 1),
        );

        self::assertEquals([new Address('sponsor@phpstan.org', 'PHPStan')], $email->getFrom());
        self::assertEquals([new Address('billing@example.com', 'Beispiel GmbH')], $email->getTo());
        self::assertSame($title, $email->getSubject());
        self::assertSame(['emails/ending.html.twig', 'emails/ending.txt.twig'], [$email->getHtmlTemplate(), $email->getTextTemplate()]);
        self::assertSame(['title' => $title, 'has_ended' => $hasEnded, 'is_unpaid' => $isUnpaid, 'is_returned' => $isReturned, 'rows' => $rows], $email->getContext());
    }
}
