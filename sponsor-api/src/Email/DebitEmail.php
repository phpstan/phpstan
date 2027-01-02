<?php declare(strict_types = 1);

namespace App\Email;

use App\Payment\Debit;
use App\Payment\Event\PaymentRequested;
use App\Sponsor\BillingDetails;
use App\Vat\Price;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mime\Address;

/** Confirms a signup by SEPA Direct Debit, whose payment takes days. The template is emails/emails/debit.vue. */
final readonly class DebitEmail
{
    public static function create(BillingDetails $billing, PaymentRequested $payment, Debit $debit): TemplatedEmail
    {
        $title = 'Your payment to PHPStan is on its way';

        return new TemplatedEmail()
            ->from(new Address('sponsor@phpstan.org', 'PHPStan'))
            ->to(new Address($billing->email, $billing->name))
            ->subject($title)
            ->htmlTemplate('emails/debit.html.twig')
            ->textTemplate('emails/debit.txt.twig')
            ->context([
                'title' => $title,
                'rows' => [
                    'Sponsorship' => $payment->tier?->label() ?? '',
                    'Period' => $payment->period?->toString() ?? '',
                    'To pay' => Price::format($payment->totalAmount),
                    'IBAN' => 'ending ' . $debit->lastFour,
                    'Mandate reference' => $debit->mandateReference,
                ],
            ]);
    }
}
