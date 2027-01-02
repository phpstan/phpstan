<?php declare(strict_types = 1);

namespace App\Email;

use App\Sponsor\BillingDetails;
use App\Sponsorship\Ending;
use App\Sponsorship\EndReason;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mime\Address;

/** Confirms a cancellation, and says when the sponsorship is over. The template is emails/emails/ending.vue. */
final readonly class EndingEmail
{
    public static function create(BillingDetails $billing, Ending $ending): TemplatedEmail
    {
        $title = $ending->reason === null ? 'Your PHPStan sponsorship is cancelled' : 'Your PHPStan sponsorship has ended';
        $rows = ['Sponsorship' => $ending->tier->label()];
        if ($ending->reason === null) {
            $rows['Ends on'] = $ending->lastDay->format('F jS, Y');
        }

        return new TemplatedEmail()
            ->from(new Address('sponsor@phpstan.org', 'PHPStan'))
            ->to(new Address($billing->email, $billing->name))
            ->subject($title)
            ->htmlTemplate('emails/ending.html.twig')
            ->textTemplate('emails/ending.txt.twig')
            ->context([
                'title' => $title,
                'has_ended' => $ending->reason !== null,
                'is_unpaid' => $ending->reason === EndReason::NotPaid,
                'is_returned' => $ending->reason === EndReason::DisputeLost,
                'rows' => $rows,
            ]);
    }
}
