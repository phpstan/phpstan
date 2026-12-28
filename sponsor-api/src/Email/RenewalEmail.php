<?php declare(strict_types = 1);

namespace App\Email;

use App\Sponsor\BillingDetails;
use App\Sponsor\PaymentMethod;
use App\Sponsorship\Plan;
use App\Sponsorship\RenewalNotice;
use App\Vat\Price;
use DateTimeImmutable;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mime\Address;

/** Announces the next payment. The template is emails/emails/renewal.vue. */
final readonly class RenewalEmail
{
    public static function create(BillingDetails $billing, RenewalNotice $notice, Plan $plan, Price $price, PaymentMethod $method, DateTimeImmutable $renewsOn): TemplatedEmail
    {
        $cardExpires = $notice === RenewalNotice::CardExpires;
        $title = $cardExpires ? 'Your card expires before your next payment' : 'Your PHPStan sponsorship renews soon';
        $rows = ['Sponsorship' => $plan->tier->label(), 'Next payment' => $renewsOn->format('F jS, Y')];
        if (!$cardExpires) {
            $rows['To pay'] = Price::format($price->total);
        }

        return new TemplatedEmail()
            ->from(new Address('sponsor@phpstan.org', 'PHPStan'))
            ->to(new Address($billing->email, $billing->name))
            ->subject($title)
            ->htmlTemplate('emails/renewal.html.twig')
            ->textTemplate('emails/renewal.txt.twig')
            ->context(['title' => $title, 'card_expires' => $cardExpires, 'rows' => $rows + ['Payment method' => $method->label()]]);
    }
}
