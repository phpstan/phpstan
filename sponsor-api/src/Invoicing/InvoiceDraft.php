<?php declare(strict_types = 1);

namespace App\Invoicing;

use App\Payment\Event\PaymentRequested;
use App\Payment\Event\PaymentSucceeded;
use App\Payment\PaymentMethodType;
use App\Vat\VatTreatment;
use DateTimeImmutable;
use DateTimeZone;

/** What we ask Fakturoid to put on the invoice of a payment that arrived. Labelled as PHPStan Pro labels its invoices. */
final readonly class InvoiceDraft
{
    private const string PAID = 'Invoice has already been paid.';
    private const string REVERSE_CHARGE = ' Invoice is in the reverse charge mode. The buyer is obligated to fill in the VAT amounts and pay the tax.';

    /**
     * @param string $paidOn the day the payment arrived in Czechia, as YYYY-MM-DD
     * @param list<string> $tags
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
            ['phpstan-sponsorship', $payment->tier->value ?? 'one-time', ...$payment->vatTreatment->invoiceTags()],
        );
    }

    /** @return array<string, mixed> the body of POST invoices.json */
    public function body(int $subjectId, int $bankAccountId): array
    {
        $isReverseCharge = $this->payment->vatTreatment === VatTreatment::ReverseCharge;

        return [
            'custom_id' => $this->payment->id->toString(),
            'subject_id' => $subjectId,
            'bank_account_id' => $bankAccountId,
            'currency' => 'EUR',
            'language' => 'en',
            'issued_on' => $this->paidOn,
            'taxable_fulfillment_due' => $this->paidOn,
            'due' => 0,
            'lines' => [[
                'name' => $this->line(),
                'quantity' => 1,
                'unit_price' => $this->payment->netAmount / 100,
                'vat_rate' => $this->payment->vatTreatment->rate(),
            ]],
            'vat_price_mode' => 'without_vat',
            'transferred_tax_liability' => $isReverseCharge,
            'supply_code' => $isReverseCharge ? 3 : null,
            'oss' => 'disabled',
            'note' => self::PAID . ($isReverseCharge ? self::REVERSE_CHARGE : ''),
            'payment_method' => match ($this->method) {
                PaymentMethodType::Card => 'card',
                PaymentMethodType::SepaDebit => 'bank',
            },
            'hide_bank_account' => true,
            'tags' => $this->tags,
        ];
    }

    private function line(): string
    {
        if ($this->payment->tier === null || $this->payment->period === null) {
            return 'One-time PHPStan Sponsorship';
        }

        return sprintf(
            'PHPStan Sponsorship: %s, %s - %s',
            $this->payment->tier->label(),
            self::day($this->payment->period->start),
            self::day($this->payment->period->end),
        );
    }

    private static function day(DateTimeImmutable $time): string
    {
        return $time->format('F jS, Y');
    }
}
