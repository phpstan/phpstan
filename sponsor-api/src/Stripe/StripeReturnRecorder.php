<?php declare(strict_types = 1);

namespace App\Stripe;

use App\Email\SendDisputeEmail;
use App\Payment\Payment;
use App\Sponsorship\EndReason;
use App\Sponsorship\Sponsorship;
use DateTimeImmutable;
use Stripe\Dispute;
use Stripe\Refund;

/** Records what the current refunds and disputes in Stripe mean for a payment and its sponsorship. What we already know is not recorded again. */
final readonly class StripeReturnRecorder
{
    /**
     * @param list<Refund> $refunds
     * @param list<Dispute> $disputes
     * @return list<string> the IDs of the refunds that we have just learned did not reach the sponsor
     */
    public static function record(array $refunds, array $disputes, Payment $payment, Sponsorship $sponsorship, DateTimeImmutable $now): array
    {
        $failed = [];
        foreach ($refunds as $refund) {
            if ($refund->status === Refund::STATUS_SUCCEEDED) {
                $payment->refunded($refund->id, $refund->amount, $now);
            } elseif ($refund->status === Refund::STATUS_FAILED && $payment->refundFailed($refund->id)) {
                $failed[] = $refund->id;
            }
        }

        foreach ($disputes as $dispute) {
            $payment->disputed($dispute->id, $dispute->amount, $dispute->reason);
            if ($dispute->status === Dispute::STATUS_LOST) {
                $payment->disputeLost($dispute->id, $dispute->amount, $now);
                $sponsorship->end(EndReason::DisputeLost);
            } elseif ($dispute->status === Dispute::STATUS_WON || $dispute->status === Dispute::STATUS_WARNING_CLOSED) {
                $payment->disputeWon($dispute->id);
            }
        }

        return $failed;
    }

    /**
     * @param list<Dispute> $disputes
     * @return list<SendDisputeEmail> the ones that wait for our answer
     */
    public static function toAnswer(array $disputes, string $paymentId, string $paymentIntentId): array
    {
        $emails = [];
        foreach ($disputes as $dispute) {
            if ($dispute->status === Dispute::STATUS_NEEDS_RESPONSE || $dispute->status === Dispute::STATUS_WARNING_NEEDS_RESPONSE) {
                $emails[] = new SendDisputeEmail($dispute->id, $paymentId, $paymentIntentId, $dispute->amount, $dispute->reason, $dispute->evidence_details->due_by);
            }
        }

        return $emails;
    }
}
