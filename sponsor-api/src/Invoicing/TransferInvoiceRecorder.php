<?php declare(strict_types = 1);

namespace App\Invoicing;

use App\Payment\Payment;
use App\Payment\PaymentMethodType;
use App\Payment\PaymentPurpose;
use App\Sponsorship\Sponsorship;
use App\Sponsorship\SponsorshipId;

/** Records what the current state of a proforma invoice in Fakturoid means for its payment and its sponsorship. What we already know is not recorded again. */
final readonly class TransferInvoiceRecorder
{
    /** @param ?Payment $payment null when we have not seen it yet */
    public static function record(TransferInvoice $invoice, ?Payment $payment, SponsorshipId $sponsorshipId, Sponsorship $sponsorship): Payment
    {
        $payment ??= Payment::request(
            $invoice->id,
            $sponsorship->sponsorId(),
            $sponsorshipId,
            match (true) {
                $invoice->isUpgrade => PaymentPurpose::Change,
                $sponsorship->isRenewedBy($invoice->period) => PaymentPurpose::Renewal,
                default => PaymentPurpose::FirstPeriod,
            },
            $invoice->tier,
            $invoice->netAmount,
            $invoice->totalAmount,
            $invoice->vatTreatment,
            $invoice->period,
            $invoice->dueOn,
        );

        if ($invoice->isUpgrade) {
            $sponsorship->upgradeInvoiced($invoice->reference);
        } else {
            // the next year starts before it is paid
            $sponsorship->periodPaid($invoice->period);
        }

        if ($invoice->isWrittenOff) {
            $payment->abandoned();
        } elseif ($invoice->paidOn !== null) {
            $payment->succeeded($invoice->paidOn, PaymentMethodType::BankTransfer, null);
        } else {
            $payment->notPaidAfterAll();
        }

        return $payment;
    }
}
