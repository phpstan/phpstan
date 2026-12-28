<?php declare(strict_types = 1);

namespace App\Email;

use App\Payment\Event\PaymentRequested;
use App\Payment\PaymentPurpose;
use App\Sponsor\BillingDetails;
use App\Vat\Price;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mime\Address;

/** Thanks for a payment that arrived. The template is emails/emails/payment.vue. */
final readonly class PaymentEmail
{
    public static function create(BillingDetails $billing, PaymentRequested $payment, string $invoiceNumber, string $pdf): TemplatedEmail
    {
        $title = match ($payment->purpose) {
            PaymentPurpose::FirstPeriod, PaymentPurpose::OneTime => 'Thank you for sponsoring PHPStan',
            PaymentPurpose::Renewal => 'Your PHPStan sponsorship was renewed',
            PaymentPurpose::Change => 'Your PHPStan sponsorship has changed',
        };
        $rows = ['Sponsorship' => $payment->tier?->label() ?? 'One-time'];
        if ($payment->period !== null) {
            $rows['Period'] = $payment->period->toString();
        }

        $rows['Paid'] = Price::format($payment->totalAmount);
        $rows['Invoice'] = $invoiceNumber;

        return new TemplatedEmail()
            ->from(new Address('sponsor@phpstan.org', 'PHPStan'))
            ->to(new Address($billing->email, $billing->name))
            ->subject($title)
            ->htmlTemplate('emails/payment.html.twig')
            ->textTemplate('emails/payment.txt.twig')
            ->context(['title' => $title, 'rows' => $rows])
            ->attach($pdf, sprintf('PHPStan-invoice-%s.pdf', $invoiceNumber), 'application/pdf');
    }
}
