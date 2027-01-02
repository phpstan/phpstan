<?php declare(strict_types = 1);

namespace App\Sponsorship;

/** Who collects the payments of a monthly or annual sponsorship. */
enum Collection: string
{
    case Stripe = 'stripe';
    /** Fakturoid issues an invoice every year, and the sponsor sends the money to our bank account. */
    case BankTransfer = 'bank-transfer';
}
