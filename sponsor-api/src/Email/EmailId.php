<?php declare(strict_types = 1);

namespace App\Email;

use App\Listing\Logo;
use App\Payment\PaymentId;
use App\Sponsor\PaymentMethod;
use App\Sponsor\SponsorId;
use App\Sponsorship\Ending;
use App\Sponsorship\ScheduledChange;
use App\Sponsorship\SponsorshipId;
use DateTimeImmutable;
use Patchlevel\EventSourcing\Aggregate\AggregateRootId;
use Patchlevel\EventSourcing\Aggregate\CustomIdBehaviour;

/** Made of what the email is about, so that nobody gets the same one twice. */
final readonly class EmailId implements AggregateRootId
{
    use CustomIdBehaviour;

    /** One for each invoice, because a payment matched by mistake may have had one before. */
    public static function ofPayment(PaymentId $paymentId, int $fakturoidId): self
    {
        return new self(sprintf('payment-%s-%d', $paymentId->toString(), $fakturoidId));
    }

    public static function ofDebit(PaymentId $paymentId): self
    {
        return new self('debit-' . $paymentId->toString());
    }

    /** One for each refused debit. A card that Stripe goes on charging is mentioned once. */
    public static function ofFailure(PaymentId $paymentId, ?string $debitId): self
    {
        return new self('payment-failed-' . $paymentId->toString() . ($debitId === null ? '' : '-' . $debitId));
    }

    /** One for each refund or lost dispute. */
    public static function ofCreditNote(string $reversalId): self
    {
        return new self('credit-note-' . $reversalId);
    }

    public static function ofTransfer(PaymentId $paymentId, TransferNotice $notice): self
    {
        return new self('transfer-' . $notice->value . '-' . $paymentId->toString());
    }

    /** One when it ends, and one each time it is cancelled before. */
    public static function ofEnding(SponsorshipId $sponsorshipId, Ending $ending): self
    {
        return new self(sprintf('ending-%s-%s', $sponsorshipId->toString(), $ending->reason === null ? 'cancelled-' . $ending->cancellation : 'ended'));
    }

    /** One for each renewal. */
    public static function ofVatNotice(SponsorshipId $sponsorshipId, DateTimeImmutable $renewsOn): self
    {
        return new self('vat-notice-' . $sponsorshipId->toString() . '-' . $renewsOn->format('Y-m-d'));
    }

    /** One for each renewal, whatever it says. */
    public static function ofRenewalNotice(SponsorshipId $sponsorshipId, DateTimeImmutable $renewsOn): self
    {
        return new self('renewal-' . $sponsorshipId->toString() . '-' . $renewsOn->format('Y-m-d'));
    }

    public static function ofScheduledChange(SponsorshipId $sponsorshipId, ScheduledChange $change): self
    {
        return new self(sprintf('scheduled-change-%s-%d', $sponsorshipId->toString(), $change->number));
    }

    /** Stripe gives another ID to a card each time it is entered. */
    public static function ofPaymentMethod(PaymentMethod $method): self
    {
        return new self('payment-method-' . $method->stripeId);
    }

    public static function ofNewSponsorship(SponsorshipId $sponsorshipId): self
    {
        return new self('team-new-' . $sponsorshipId->toString());
    }

    /** The one to us about the same as the one to the sponsor. */
    public static function ofTeamEnding(SponsorshipId $sponsorshipId, Ending $ending): self
    {
        return new self('team-' . self::ofEnding($sponsorshipId, $ending)->toString());
    }

    public static function ofDispute(string $disputeId): self
    {
        return new self('team-dispute-' . $disputeId);
    }

    /** One for each file. */
    /** @param ?DateTimeImmutable $replacedAt when we got the logo before it, because a sponsor may go back to an older one */
    public static function ofLogo(SponsorId $sponsorId, Logo $logo, ?DateTimeImmutable $replacedAt): self
    {
        return new self(sprintf('team-logo-%s-%s-%d', $sponsorId->toString(), $logo->hash(), $replacedAt?->getTimestamp() ?? 0));
    }
}
