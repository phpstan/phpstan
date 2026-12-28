<?php declare(strict_types = 1);

namespace App\Payment;

enum PaymentMethodType: string
{
    case Card = 'card';
    case SepaDebit = 'sepa-debit';
    case BankTransfer = 'bank-transfer';

    /** What Fakturoid calls it. */
    public function onInvoice(): string
    {
        return $this === self::Card ? 'card' : 'bank';
    }
}
