<?php declare(strict_types = 1);

namespace App\Sponsorship\Event;

use Patchlevel\EventSourcing\Attribute\Event;

/** Fakturoid issued the extra invoice for an upgrade paid by bank transfer. */
#[Event('sponsorship.upgrade_invoiced')]
final readonly class UpgradeInvoiced
{
    /** @param string $reference see TransferUpgrade::reference() */
    public function __construct(public string $reference)
    {
    }
}
