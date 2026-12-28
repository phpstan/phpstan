<?php declare(strict_types = 1);

namespace App\Tests\Unit\Email;

use App\Email\ConfirmationEmail;
use App\Email\NewAddressEmail;
use App\Email\OldAddressEmail;
use App\Email\SignInEmail;
use App\Sponsor\BillingDetails;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mime\Address;

#[CoversClass(ConfirmationEmail::class)]
#[CoversClass(NewAddressEmail::class)]
#[CoversClass(OldAddressEmail::class)]
#[CoversClass(SignInEmail::class)]
#[UsesClass(BillingDetails::class)]
final class AccessEmailsTest extends TestCase
{
    public function testConfirmation(): void
    {
        $email = ConfirmationEmail::create('a@example.com', '012345');

        self::assertEquals([new Address('sponsor@phpstan.org', 'PHPStan')], $email->getFrom());
        self::assertEquals([new Address('a@example.com')], $email->getTo());
        self::assertSame('012345 is your PHPStan code', $email->getSubject());
        self::assertSame(['emails/confirmation.html.twig', 'emails/confirmation.txt.twig'], [$email->getHtmlTemplate(), $email->getTextTemplate()]);
        self::assertSame(['title' => 'Confirm your email', 'code' => '012345'], $email->getContext());
    }

    public function testNewAddress(): void
    {
        $email = NewAddressEmail::create('a@example.com', 'https://phpstan.org/sponsor/manage#email=token');

        self::assertEquals([new Address('sponsor@phpstan.org', 'PHPStan')], $email->getFrom());
        self::assertEquals([new Address('a@example.com')], $email->getTo());
        self::assertSame('Confirm your new email', $email->getSubject());
        self::assertSame(['emails/new-address.html.twig', 'emails/new-address.txt.twig'], [$email->getHtmlTemplate(), $email->getTextTemplate()]);
        self::assertSame(['title' => 'Confirm your new email', 'url' => 'https://phpstan.org/sponsor/manage#email=token'], $email->getContext());
    }

    public function testOldAddress(): void
    {
        $email = OldAddressEmail::create(new BillingDetails('A', 'a@example.com', 'Street 1', 'City', '10115', 'DE', null));

        self::assertEquals([new Address('sponsor@phpstan.org', 'PHPStan')], $email->getFrom());
        self::assertEquals([new Address('a@example.com', 'A')], $email->getTo());
        self::assertSame('Your PHPStan sponsorship has a new email', $email->getSubject());
        self::assertSame(['emails/old-address.html.twig', 'emails/old-address.txt.twig'], [$email->getHtmlTemplate(), $email->getTextTemplate()]);
        self::assertSame(['title' => 'Your PHPStan sponsorship has a new email'], $email->getContext());
    }

    #[TestWith([false, 'Sign in to your PHPStan sponsorship'])]
    #[TestWith([true, 'You already have a PHPStan sponsor account'])]
    public function testSignIn(bool $fromForm, string $title): void
    {
        $email = SignInEmail::create('a@example.com', 'https://phpstan.org/sponsor/manage#token', $fromForm);

        self::assertEquals([new Address('sponsor@phpstan.org', 'PHPStan')], $email->getFrom());
        self::assertEquals([new Address('a@example.com')], $email->getTo());
        self::assertSame($title, $email->getSubject());
        self::assertSame(['emails/sign-in.html.twig', 'emails/sign-in.txt.twig'], [$email->getHtmlTemplate(), $email->getTextTemplate()]);
        self::assertSame(['title' => $title, 'url' => 'https://phpstan.org/sponsor/manage#token', 'is_from_form' => $fromForm], $email->getContext());
    }
}
