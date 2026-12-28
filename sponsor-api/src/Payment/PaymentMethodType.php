<?php declare(strict_types = 1);

namespace App\Payment;

enum PaymentMethodType: string
{
    case Card = 'card';
    case SepaDebit = 'sepa-debit';
    case BankTransfer = 'bank-transfer';
}
