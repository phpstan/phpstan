<?php declare(strict_types = 1);

namespace App\Email;

use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mime\Address;

/** Asks for a confirmation of the address that a sponsor entered in the portal. The template is emails/emails/new-address.vue. */
final readonly class NewAddressEmail
{
    public static function create(string $address, string $url): TemplatedEmail
    {
        $title = 'Confirm your new email';

        return new TemplatedEmail()
            ->from(new Address('sponsor@phpstan.org', 'PHPStan'))
            ->to($address)
            ->subject($title)
            ->htmlTemplate('emails/new-address.html.twig')
            ->textTemplate('emails/new-address.txt.twig')
            ->context(['title' => $title, 'url' => $url]);
    }
}
