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
                ->subject(sprintf('Invoice %s of %s is long overdue', $message->invoiceNumber, $billing->name))
                ->text(sprintf(
                    "%s was due on %s and has not arrived: %s\n\nTo end the sponsorship, delete its recurring invoice in Fakturoid.\n",
                    Price::format($payment->totalAmount),
                    self::day($message->dueOn),
                    $message->fakturoidUrl,
                ));
        }

        $isOverdue = $message->notice === TransferNotice::Overdue;
        $title = $isOverdue ? 'Your PHPStan invoice is overdue' : 'Invoice for your PHPStan sponsorship';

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
                    'Invoice' => $message->invoiceNumber,
                    'To pay' => Price::format($payment->totalAmount),
                    'Due date' => self::day($message->dueOn),
                    'IBAN' => $message->iban,
                    'BIC' => $message->bic,
                    'Payment reference' => $message->variableSymbol,
                ],
            ])
            ->attach($pdf, sprintf('PHPStan-invoice-%s.pdf', $message->invoiceNumber), 'application/pdf');
    }

    private static function day(string $date): string
    {
        return new DateTimeImmutable($date)->format('F jS, Y');
    }
}
