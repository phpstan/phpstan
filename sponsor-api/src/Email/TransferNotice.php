<?php declare(strict_types = 1);

namespace App\Email;

/** What we write about a proforma invoice for a bank transfer. */
enum TransferNotice: string
{
    case Issued = 'issued';
    case Overdue = 'overdue';
    /** To us, because only we decide to end the sponsorship. */
    case LongOverdue = 'long-overdue';
}
