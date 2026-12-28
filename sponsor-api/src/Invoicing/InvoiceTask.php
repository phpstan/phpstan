<?php declare(strict_types = 1);

namespace App\Invoicing;

/** What is left to do about an issued invoice. */
enum InvoiceTask
{
    case Settle;
    case ShareNumber;
    case StorePdf;
}
