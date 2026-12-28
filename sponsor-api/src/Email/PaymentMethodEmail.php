<?php declare(strict_types = 1);

namespace App\Email;

use App\Sponsor\BillingDetails;
use App\Sponsor\PaymentMethod;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mime\Address;

/** Confirms another card or IBAN, in case somebody else changed it. The template is emails/emails/payment-method.vue. */
final readonly class PaymentMethodEmail
{
    public static function create(BillingDetails $billing, PaymentMethod $method): TemplatedEmail
    {
        $title = 'Your PHPStan sponsorship has a new payment method';

        return new TemplatedEmail()
            ->from(new Address('sponsor@phpstan.org', 'PHPStan'))
            ->to(new Address($billing->email, $billing->name))
            ->subject($title)
            ->htmlTemplate('emails/payment-method.html.twig')
            ->textTemplate('emails/payment-method.txt.twig')
            ->context(['title' => $title, 'rows' => ['Payment method' => $method->label()]]);
    }
}
