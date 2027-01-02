<?php declare(strict_types = 1);

namespace App\Email;

use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mime\Address;

/** The template is emails/emails/sign-in.vue. */
final readonly class SignInEmail
{
    /** @param bool $fromForm whether the visitor was starting a new sponsorship, unaware of their account */
    public static function create(string $address, string $url, bool $fromForm): TemplatedEmail
    {
        $title = $fromForm ? 'You already have a PHPStan sponsor account' : 'Sign in to your PHPStan sponsorship';

        return new TemplatedEmail()
            ->from(new Address('sponsor@phpstan.org', 'PHPStan'))
            ->to($address)
            ->subject($title)
            ->htmlTemplate('emails/sign-in.html.twig')
            ->textTemplate('emails/sign-in.txt.twig')
            ->context(['title' => $title, 'url' => $url, 'is_from_form' => $fromForm]);
    }
}
