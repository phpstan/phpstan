<?php declare(strict_types = 1);

namespace App\Invoicing;

use App\Payment\Event\PaymentRequested;
use App\Payment\Event\PaymentSucceeded;
use App\Payment\PaymentMethodType;
use App\Payment\PaymentPurpose;
use DateTimeZone;

/** What we ask Fakturoid to put on the invoice of a payment that arrived through Stripe. */
final readonly class InvoiceDraft
{
    private const string PAID = 'Invoice has already been paid.';

    /**
     * @param string $paidOn the day the payment arrived in Czechia, as YYYY-MM-DD
     * @param non-empty-list<string> $tags
     */
    private function __construct(
        private PaymentRequested $payment,
        private PaymentMethodType $method,
        public string $paidOn,
        public array $tags,
    )
    {
    }

    public static function of(PaymentRequested $payment, PaymentSucceeded $success): self
    {
        return new self(
            $payment,
            $success->method,
            $success->paidAt->setTimezone(new DateTimeZone('Europe/Prague'))->format('Y-m-d'),
            InvoiceFields::tags($payment->tier->value ?? 'one-time', $payment->vatTreatment),
        );
    }

    /** @return array<string, mixed> the body of POST invoices.json */
    public function body(int $subjectId, int $bankAccountId): array
    {
        return [
            'custom_id' => $this->payment->id->toString(),
            'issued_on' => $this->paidOn,
            'taxable_fulfillment_due' => $this->paidOn,
            'due' => 0,
            'payment_method' => match ($this->method) {
                PaymentMethodType::Card => 'card',
                PaymentMethodType::SepaDebit, PaymentMethodType::BankTransfer => 'bank',
            },
            'hide_bank_account' => true,
        ] + InvoiceFields::of($subjectId, $bankAccountId, $this->line(), $this->payment->netAmount, $this->payment->vatTreatment, $this->tags, self::PAID);
    }

    private function line(): string
    {
        if ($this->payment->tier === null || $this->payment->period === null) {
            return 'One-time PHPStan Sponsorship';
        }

        $line = sprintf('PHPStan Sponsorship: %s, %s', $this->payment->tier->label(), $this->payment->period->toString());

        return $this->payment->purpose === PaymentPurpose::Change ? $line . ', less the unused time of the previous plan' : $line;
    }
}
