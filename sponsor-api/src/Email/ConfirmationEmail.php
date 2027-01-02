<?php declare(strict_types = 1);

namespace App\Email;

use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mime\Address;

/** Holds the code for the form. The template is emails/emails/confirmation.vue. */
final readonly class ConfirmationEmail
{
    public static function create(string $address, string $code): TemplatedEmail
    {
        return new TemplatedEmail()
            ->from(new Address('sponsor@phpstan.org', 'PHPStan'))
            ->to($address)
            // phones show it in the notification
            ->subject($code . ' is your PHPStan code')
            ->htmlTemplate('emails/confirmation.html.twig')
            ->textTemplate('emails/confirmation.txt.twig')
            ->context(['title' => 'Confirm your email', 'code' => $code]);
    }
}
