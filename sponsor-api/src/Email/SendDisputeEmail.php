<?php declare(strict_types = 1);

namespace App\Email;

/** We have to answer a dispute in Stripe, otherwise we lose it. */
final readonly class SendDisputeEmail
{
    /**
     * @param int $amount euro cents
     * @param ?int $answerBy timestamp
     */
    public function __construct(
        public string $disputeId,
        public string $paymentId,
        public string $paymentIntentId,
        public int $amount,
        public string $reason,
        public ?int $answerBy,
    )
    {
    }
}
