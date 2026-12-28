<?php declare(strict_types = 1);

namespace App\Email;

use App\Listing\ListingDetails;
use App\Listing\Logo;
use App\Payment\Event\PaymentRequested;
use App\Sponsor\BillingDetails;
use App\Sponsorship\Ending;
use App\Sponsorship\EndReason;
use App\Sponsorship\Tier;
use App\Vat\Price;
use DateTimeImmutable;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/** Tells us what happened, in plain text. */
final readonly class TeamEmail
{
    public static function newSponsorship(BillingDetails $billing, PaymentRequested $payment, bool $isPaid): Email
    {
        $period = $payment->period === null ? '' : sprintf(' for %s', $payment->period->toString());

        return self::create(
            sprintf('New sponsorship: %s, %s', $billing->name, $payment->tier?->label() ?? 'one-time'),
            sprintf("%s: %s%s\nEmail: %s\n", $isPaid ? 'Paid' : 'To pay by bank transfer', Price::format($payment->totalAmount), $period, $billing->email),
        );
    }

    public static function ending(BillingDetails $billing, Ending $ending): Email
    {
        return self::create(
            sprintf('Sponsorship %s: %s, %s', $ending->reason === null ? 'cancelled' : 'ended', $billing->name, $ending->tier->label()),
            match ($ending->reason) {
                null => sprintf('It ends on %s.', $ending->lastDay->format('F jS, Y')),
                EndReason::Cancelled => 'It was cancelled.',
                EndReason::NotPaid => 'The sponsor has not paid for it.',
                EndReason::DisputeLost => 'The bank took the payment back.',
            } . sprintf("\nEmail: %s\n", $billing->email),
        );
    }

    public static function dispute(BillingDetails $billing, SendDisputeEmail $dispute): Email
    {
        return self::create(
            sprintf('Disputed payment: %s, %s', $billing->name, Price::format($dispute->amount)),
            sprintf(
                "Reason: %s\nAnswer%s in Stripe: https://dashboard.stripe.com/payments/%s\n",
                $dispute->reason,
                $dispute->answerBy === null ? '' : ' by ' . new DateTimeImmutable('@' . $dispute->answerBy)->format('F jS, Y'),
                $dispute->paymentIntentId,
            ),
        );
    }

    public static function logo(BillingDetails $billing, Tier $tier, ?ListingDetails $listing, Logo $logo): Email
    {
        return self::create(
            sprintf('Logo: %s, %s', $billing->name, $tier->label()),
            sprintf("%sEmail: %s\n", $listing === null ? '' : sprintf("Name: %s\nLink: %s\n", $listing->name, $listing->url ?? 'none'), $billing->email),
        )->attach($logo->content, 'logo.' . $logo->extension);
    }

    private static function create(string $subject, string $text): Email
    {
        return new Email()
            ->from(new Address('sponsor@phpstan.org', 'PHPStan'))
            ->to('sponsor@phpstan.org')
            ->subject($subject)
            ->text($text);
    }
}
