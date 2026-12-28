<?php declare(strict_types = 1);

namespace App\Email;

use App\Payment\Event\PaymentRequested;
use App\Sponsor\BillingDetails;
use App\Vat\Price;
use DateTimeImmutable;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/** Asks for a bank transfer. The template is emails/emails/transfer.vue. */
final readonly class TransferEmail
{
    public static function create(BillingDetails $billing, PaymentRequested $payment, SendTransferEmail $message, string $pdf): Email
    {
        if ($message->notice === TransferNotice::LongOverdue) {
            return new Email()
                ->from(new Address('sponsor@phpstan.org', 'PHPStan'))
                ->to('sponsor@phpstan.org')
                ->subject(sprintf('Proforma invoice %s of %s is long overdue', $message->proformaNumber, $billing->name))
                ->text(sprintf(
                    "%s was due on %s and has not arrived: %s\n\nTo end the sponsorship, delete its recurring invoice in Fakturoid.\n",
                    Price::format($payment->totalAmount),
                    self::day($message->dueOn),
                    $message->fakturoidUrl,
                ));
        }

        $isOverdue = $message->notice === TransferNotice::Overdue;
        $title = $isOverdue ? 'Your PHPStan sponsorship payment is overdue' : 'Proforma invoice for your PHPStan sponsorship';

        return new TemplatedEmail()
            ->from(new Address('sponsor@phpstan.org', 'PHPStan'))
            ->to(new Address($billing->email, $billing->name))
            ->subject($title)
            ->htmlTemplate('emails/transfer.html.twig')
            ->textTemplate('emails/transfer.txt.twig')
            ->context([
                'title' => $title,
                'is_overdue' => $isOverdue,
                'rows' => [
                    'Sponsorship' => $payment->tier?->label() ?? '',
                    'Period' => $payment->period?->toString() ?? '',
                    'Proforma invoice' => $message->proformaNumber,
                    'To pay' => Price::format($payment->totalAmount),
                    'Due date' => self::day($message->dueOn),
                    'IBAN' => $message->iban,
                    'BIC' => $message->bic,
                    'Payment reference' => $message->variableSymbol,
                ],
            ])
            ->attach($pdf, sprintf('PHPStan-proforma-invoice-%s.pdf', $message->proformaNumber), 'application/pdf');
    }

    private static function day(string $date): string
    {
        return new DateTimeImmutable($date)->format('F jS, Y');
    }
}
