<?php declare(strict_types = 1);

namespace App\Email;

use App\Sponsor\BillingDetails;
use App\Vat\Price;
use App\Vat\VatId;
use App\Vat\ViesAnswer;
use DateTimeImmutable;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mime\Address;

/** Warns a sponsor who has not paid VAT so far. The template is emails/emails/vat-notice.vue. */
final readonly class VatNoticeEmail
{
    public static function create(BillingDetails $billing, Price $price, DateTimeImmutable $renewsOn, ViesAnswer $vies): TemplatedEmail
    {
        $title = $vies === ViesAnswer::Unavailable
            ? 'VAT may be added to your PHPStan sponsorship'
            : 'VAT will be added to your PHPStan sponsorship';

        return new TemplatedEmail()
            ->from(new Address('sponsor@phpstan.org', 'PHPStan'))
            ->to(new Address($billing->email, $billing->name))
            ->subject($title)
            ->htmlTemplate('emails/vat-notice.html.twig')
            ->textTemplate('emails/vat-notice.txt.twig')
            ->context([
                'title' => $title,
                'is_unanswered' => $vies === ViesAnswer::Unavailable,
                'rows' => [
                    'VAT ID' => VatId::fromInput($billing->country, $billing->vatId ?? '')->toString(),
                    'Next payment' => $renewsOn->format('F jS, Y'),
                    'Price' => sprintf('%s with VAT, instead of %s', Price::format($price->total), Price::format($price->net)),
                ],
            ]);
    }
}
