<?php declare(strict_types = 1);

namespace App\Stripe;

use App\Payment\Payment;
use App\Payment\PaymentPurpose;
use App\Sponsor\SponsorId;
use App\Sponsorship\Sponsorship;

/**
 * Records what the current state of an invoice in Stripe means for its payment and its sponsorship.
 *
 * It does not matter which webhook brought us here, how many times, or in what order: what we already know is not
 * recorded again.
 */
final readonly class StripeInvoiceRecorder
{
    /** @param ?Payment $payment null when we have not seen the invoice yet */
    public static function record(StripeInvoice $invoice, ?Payment $payment, Sponsorship $sponsorship, SponsorId $sponsorId): Payment
    {
        $payment ??= Payment::request(
            $invoice->id,
            $sponsorId,
            $invoice->sponsorshipId,
            $invoice->purpose,
            $invoice->tier,
            $invoice->netAmount,
            $invoice->totalAmount,
            $invoice->vatTreatment,
            $invoice->period,
        );

        if ($invoice->paidAt !== null && $invoice->paidBy !== null) {
            $isNew = $payment->succeeded($invoice->paidAt, $invoice->paidBy, $invoice->chargeId);
            if ($invoice->period === null) {
                $sponsorship->oneTimePaymentArrived();
            } elseif ($invoice->purpose === PaymentPurpose::Change) {
                // the sponsorship may already wait for the payment of another change
                if ($isNew) {
                    $sponsorship->changePaid($invoice->period);
                }
            } else {
                $sponsorship->periodPaid($invoice->period);
            }
        } elseif ($invoice->status === StripeInvoiceStatus::Void) {
            $isNew = $payment->abandoned();
            if ($invoice->purpose !== PaymentPurpose::Change) {
                $sponsorship->firstPaymentAbandoned();
            } elseif ($isNew) {
                $sponsorship->changePaymentFailed();
            }
        } elseif ($invoice->status === StripeInvoiceStatus::Uncollectible) {
            $payment->abandoned();
        } elseif ($invoice->isDebitSent) {
            $payment->processing();
            $sponsorship->debitSent();
        } elseif ($invoice->needsConfirmation) {
            $isNew = $payment->confirmationRequested();
            if ($isNew && $invoice->purpose === PaymentPurpose::Renewal) {
                // Stripe waits for the sponsor and does not try again
                $sponsorship->renewalFailed($invoice->nextAttempt);
            }
        } elseif ($invoice->failure !== null) {
            $isNew = $payment->failed($invoice->attempt, $invoice->failure, $invoice->nextAttempt);
            if ($isNew && $invoice->purpose === PaymentPurpose::Renewal) {
                $sponsorship->renewalFailed($invoice->nextAttempt);
            }
        }

        return $payment;
    }
}
