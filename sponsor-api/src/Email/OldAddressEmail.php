<?php declare(strict_types = 1);

namespace App\Email;

use App\Sponsor\BillingDetails;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mime\Address;

/** Tells the previous address, in case somebody else changed it. The template is emails/emails/old-address.vue. */
final readonly class OldAddressEmail
{
    /** @param BillingDetails $billing with the previous address */
    public static function create(BillingDetails $billing): TemplatedEmail
    {
        $title = 'Your PHPStan sponsorship has a new email';

        return new TemplatedEmail()
            ->from(new Address('sponsor@phpstan.org', 'PHPStan'))
            ->to(new Address($billing->email, $billing->name))
            ->subject($title)
            ->htmlTemplate('emails/old-address.html.twig')
            ->textTemplate('emails/old-address.txt.twig')
            ->context(['title' => $title]);
    }
}
