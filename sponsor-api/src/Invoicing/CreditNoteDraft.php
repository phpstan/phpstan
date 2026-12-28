<?php declare(strict_types = 1);

namespace App\Invoicing;

use App\Payment\Event\PaymentRequested;
use App\Payment\Event\PaymentSucceeded;
use App\Payment\MoneyReturned;
use DateTimeZone;

/** What we ask Fakturoid to put on a credit note. */
final readonly class CreditNoteDraft
{
    private const string RETURNED = 'The money has already been returned.';

    /**
     * @param string $reversalId of the refund or the dispute in Stripe
     * @param string $issuedOn the day in Prague, as YYYY-MM-DD
     */
    private function __construct(
        private PaymentRequested $payment,
        private PaymentSucceeded $success,
        private string $reversalId,
        private int $amount,
        public string $issuedOn,
    )
    {
    }

    public static function of(PaymentRequested $payment, PaymentSucceeded $success, string $reversalId, MoneyReturned $returned): self
    {
        return new self($payment, $success, $reversalId, $returned->amount, $returned->at->setTimezone(new DateTimeZone('Europe/Prague'))->format('Y-m-d'));
    }

    /**
     * Fakturoid corrects an invoice only once. What is returned later gets an ordinary invoice with a negative amount.
     *
     * @return array<string, mixed> the body of POST invoices.json
     */
    public function body(Invoice $invoice, int $subjectId, int $bankAccountId): array
    {
        $tags = InvoiceFields::tags($this->payment->tier->value ?? 'one-time', $this->payment->vatTreatment);

        return ($invoice->isCorrected() ? [] : ['document_type' => 'correction', 'correction_id' => $invoice->fakturoidId()]) + [
            'custom_id' => $this->reversalId,
            'issued_on' => $this->issuedOn,
            'taxable_fulfillment_due' => $this->issuedOn,
            'due' => 0,
            'payment_method' => $this->success->method->onInvoice(),
            'hide_bank_account' => true,
            // the amount that went back includes the VAT
            'vat_price_mode' => 'from_total_with_vat',
        ] + InvoiceFields::of($subjectId, $bankAccountId, 'Refund of invoice ' . $invoice->number(), -$this->amount, $this->payment->vatTreatment, $tags, self::RETURNED);
    }
}
