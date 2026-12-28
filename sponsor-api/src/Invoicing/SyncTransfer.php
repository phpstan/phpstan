<?php declare(strict_types = 1);

namespace App\Invoicing;

/** Bring a sponsorship paid by bank transfer and its invoices in Fakturoid in line. */
final readonly class SyncTransfer
{
    public function __construct(public string $sponsorshipId)
    {
    }
}
