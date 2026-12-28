<?php declare(strict_types = 1);

namespace App\Email;

use App\Invoicing\Event\CreditNoteIssued;
use App\Payment\Event\PaymentRequested;
use App\Sponsor\BillingDetails;
use App\Vat\Price;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mime\Address;

/** Says that money went back, by our refund or by the sponsor's bank. The template is emails/emails/credit-note.vue. */
final readonly class CreditNoteEmail
{
    public static function create(BillingDetails $billing, PaymentRequested $payment, string $invoiceNumber, CreditNoteIssued $creditNote, bool $isDispute, string $pdf): TemplatedEmail
    {
        $title = $isDispute ? 'Your payment to PHPStan was returned' : 'Your refund from PHPStan';

        return new TemplatedEmail()
            ->from(new Address('sponsor@phpstan.org', 'PHPStan'))
            ->to(new Address($billing->email, $billing->name))
            ->subject($title)
            ->htmlTemplate('emails/credit-note.html.twig')
            ->textTemplate('emails/credit-note.txt.twig')
            ->context([
                'title' => $title,
                'is_dispute' => $isDispute,
                'rows' => [
                    'Sponsorship' => $payment->tier?->label() ?? 'One-time',
                    'Returned' => Price::format($creditNote->amount),
                    'Invoice' => $invoiceNumber,
                    'Credit note' => $creditNote->number,
                ],
            ])
            ->attach($pdf, sprintf('PHPStan-credit-note-%s.pdf', $creditNote->number), 'application/pdf');
    }
}
