<?php declare(strict_types = 1);

namespace App\Email;

use App\Payment\Event\PaymentRequested;
use App\Payment\PaymentPurpose;
use App\Sponsor\BillingDetails;
use App\Vat\Price;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mime\Address;

/** Says what a refused payment means and what to do about it. The template is emails/emails/payment-failed.vue. */
final readonly class PaymentFailedEmail
{
    public static function create(BillingDetails $billing, PaymentRequested $payment): TemplatedEmail
    {
        $title = 'Your payment to PHPStan failed';

        return new TemplatedEmail()
            ->from(new Address('sponsor@phpstan.org', 'PHPStan'))
            ->to(new Address($billing->email, $billing->name))
            ->subject($title)
            ->htmlTemplate('emails/payment-failed.html.twig')
            ->textTemplate('emails/payment-failed.txt.twig')
            ->context([
                'title' => $title,
                'is_renewal' => $payment->purpose === PaymentPurpose::Renewal,
                'is_change' => $payment->purpose === PaymentPurpose::Change,
                'rows' => [
                    'Sponsorship' => $payment->tier?->label() ?? '',
                    'Period' => $payment->period?->toString() ?? '',
                    'To pay' => Price::format($payment->totalAmount),
                ],
            ]);
    }
}
