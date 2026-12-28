<?php declare(strict_types = 1);

namespace App\Stripe;

use App\Email\SendDebitEmail;
use App\Email\SendPaymentFailedEmail;
use App\Invoicing\IssueInvoice;
use App\Payment\GiveUpDebit;
use App\Payment\PaymentId;
use App\Payment\PaymentMethodType;
use App\Payment\PaymentPurpose;
use App\Sponsorship\Period;
use App\Sponsorship\SponsorshipId;
use App\Sponsorship\Tier;
use App\Vat\Price;
use App\Vat\VatTreatment;
use DateTimeImmutable;
use Stripe\Charge;
use Stripe\Invoice;
use Stripe\InvoiceLineItem;
use Stripe\PaymentIntent;
use Stripe\StripeObject;
use UnexpectedValueException;

/** What we need to know about one of our invoices in Stripe, as it is right now. Amounts are in euro cents. */
final readonly class StripeInvoice
{
    /**
     * @param positive-int $attempt how many times Stripe has tried to collect it
     * @param ?string $failure why the last attempt failed
     * @param bool $isDebitSent whether a SEPA debit is on its way
     * @param ?string $failedDebitId when the last charge was a SEPA debit
     * @param ?DateTimeImmutable $paidAt set once it is paid, together with $paidBy
     * @param ?string $chargeId null when we marked it as paid outside Stripe
     */
    private function __construct(
        public PaymentId $id,
        public SponsorshipId $sponsorshipId,
        public PaymentPurpose $purpose,
        public ?Tier $tier,
        public int $netAmount,
        public int $totalAmount,
        public VatTreatment $vatTreatment,
        public ?Period $period,
        public StripeInvoiceStatus $status,
        public int $attempt,
        public ?DateTimeImmutable $nextAttempt,
        public ?string $failure,
        public bool $needsConfirmation,
        public bool $isDebitSent,
        private ?string $failedDebitId,
        public ?DateTimeImmutable $paidAt,
        public ?PaymentMethodType $paidBy,
        public ?string $chargeId,
    )
    {
    }

    /** @param ?PaymentIntent $payment with the expanded latest_charge */
    public static function fromStripe(Invoice $invoice, ?PaymentIntent $payment): self
    {
        $metadata = StripeCatalog::invoiceMetadata($invoice);
        $purpose = match ($invoice->billing_reason) {
            'manual' => PaymentPurpose::OneTime,
            'subscription_create' => PaymentPurpose::FirstPeriod,
            'subscription_cycle' => PaymentPurpose::Renewal,
            'subscription_update' => PaymentPurpose::Change,
            default => throw new UnexpectedValueException(sprintf('Invoice %s was created for %s.', $invoice->id, $invoice->billing_reason ?? 'no reason')),
        };

        $line = self::mainLine($invoice);
        $net = $invoice->total_excluding_tax ?? $invoice->total;
        $treatment = VatTreatment::from($metadata[StripeCatalog::VAT_TREATMENT] ?? '');
        if (Price::of($net, $treatment)->total !== $invoice->total) {
            throw new UnexpectedValueException(sprintf('The VAT on invoice %s is not %d %%.', $invoice->id, $treatment->rate()));
        }

        $status = StripeInvoiceStatus::from($invoice->status ?? '');
        $charge = null;
        $paidOutsideAt = null;
        if ($status === StripeInvoiceStatus::Paid) {
            $charge = $payment?->latest_charge;
            $paidOutsideAt = $payment === null && $invoice->amount_paid === $invoice->total ? $invoice->status_transitions->paid_at : null;
            if (!$charge instanceof Charge && $paidOutsideAt === null) {
                throw new UnexpectedValueException(sprintf('Invoice %s was paid without a charge.', $invoice->id));
            }
        }

        $error = $payment?->last_payment_error;

        return new self(
            PaymentId::fromString($invoice->id),
            SponsorshipId::fromString($metadata[StripeCatalog::SPONSORSHIP_ID] ?? ''),
            $purpose,
            StripeCatalog::tier(self::product($line)),
            $net,
            $invoice->total,
            $treatment,
            $purpose === PaymentPurpose::OneTime ? null : new Period(self::time($line->period->start), self::time($line->period->end)),
            $status,
            max(1, $invoice->attempt_count),
            $invoice->next_payment_attempt === null ? null : self::time($invoice->next_payment_attempt),
            $error === null ? null : self::failure($error),
            $payment?->status === PaymentIntent::STATUS_REQUIRES_ACTION,
            // cards never take so long that an invoice would say it
            $payment?->status === PaymentIntent::STATUS_PROCESSING,
            in_array($payment?->status, [PaymentIntent::STATUS_REQUIRES_PAYMENT_METHOD, PaymentIntent::STATUS_REQUIRES_ACTION], true) ? self::debitId($payment->latest_charge) : null,
            match (true) {
                // it was charged days before
                self::debitId($charge) !== null && $invoice->status_transitions->paid_at !== null => self::time($invoice->status_transitions->paid_at),
                $charge !== null => self::time($charge->created),
                $paidOutsideAt !== null => self::time($paidOutsideAt),
                default => null,
            },
            match ($charge === null ? null : $charge->payment_method_details?->type) {
                null => $paidOutsideAt === null ? null : PaymentMethodType::BankTransfer,
                'card' => PaymentMethodType::Card,
                'sepa_debit' => PaymentMethodType::SepaDebit,
                default => throw new UnexpectedValueException(sprintf('Invoice %s was paid by an unknown method.', $invoice->id)),
            },
            $charge?->id,
        );
    }

    /** What to do once the state of the invoice is recorded. */
    public function nextMessage(): IssueInvoice | SendDebitEmail | GiveUpDebit | SendPaymentFailedEmail | null
    {
        $id = $this->id->toString();
        if ($this->status === StripeInvoiceStatus::Paid) {
            return new IssueInvoice($id);
        }

        if ($this->status !== StripeInvoiceStatus::Open) {
            return null;
        }

        return match (true) {
            $this->isDebitSent => $this->purpose === PaymentPurpose::FirstPeriod ? new SendDebitEmail($id) : null,
            $this->purpose === PaymentPurpose::Renewal => $this->failure !== null || $this->needsConfirmation ? new SendPaymentFailedEmail($id, $this->failedDebitId, $this->needsConfirmation) : null,
            $this->failedDebitId !== null => new GiveUpDebit($id, $this->failedDebitId),
            default => null,
        };
    }

    private static function debitId(Charge | string | null $charge): ?string
    {
        return $charge instanceof Charge && $charge->payment_method_details?->type === 'sepa_debit' ? $charge->id : null;
    }

    /** The one for the latest period. The negative ones are the unused time of the previous plan. The first of more changes is the last one. */
    private static function mainLine(Invoice $invoice): InvoiceLineItem
    {
        $main = null;
        foreach ($invoice->lines->data as $line) {
            if ($line->amount > 0 && ($main === null || $line->period->end > $main->period->end)) {
                $main = $line;
            }
        }

        return $main ?? throw new UnexpectedValueException(sprintf('Invoice %s charges nothing.', $invoice->id));
    }

    private static function product(InvoiceLineItem $line): string
    {
        $details = $line->pricing['price_details'] ?? null;
        $product = $details instanceof StripeObject ? $details['product'] : null;

        return is_string($product) ? $product : throw new UnexpectedValueException(sprintf('Line %s has no product.', $line->id));
    }

    private static function failure(StripeObject $error): string
    {
        $reason = $error['decline_code'] ?? $error['code'] ?? null;

        return is_string($reason) ? $reason : 'unknown';
    }

    private static function time(int $timestamp): DateTimeImmutable
    {
        return new DateTimeImmutable('@' . $timestamp);
    }
}
