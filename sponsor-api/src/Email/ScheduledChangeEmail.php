<?php declare(strict_types = 1);

namespace App\Email;

use App\Sponsor\BillingDetails;
use App\Sponsorship\Frequency;
use App\Sponsorship\ScheduledChange;
use App\Vat\Price;
use App\Vat\VatTreatment;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mime\Address;

/** Confirms a change that waits for the renewal. The template is emails/emails/scheduled-change.vue. */
final readonly class ScheduledChangeEmail
{
    public static function create(BillingDetails $billing, ScheduledChange $change, VatTreatment $treatment): TemplatedEmail
    {
        $title = 'Your PHPStan sponsorship will change';
        $price = Price::format(Price::of($change->plan->price, $treatment)->total);

        return new TemplatedEmail()
            ->from(new Address('sponsor@phpstan.org', 'PHPStan'))
            ->to(new Address($billing->email, $billing->name))
            ->subject($title)
            ->htmlTemplate('emails/scheduled-change.html.twig')
            ->textTemplate('emails/scheduled-change.txt.twig')
            ->context(['title' => $title, 'rows' => [
                'New sponsorship' => $change->plan->tier->label(),
                'Starts on' => $change->startsOn->format('F jS, Y'),
                'Price' => $price . ($change->plan->frequency === Frequency::Annual ? ' a year' : ' a month'),
            ]]);
    }
}
