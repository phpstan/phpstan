<?php declare(strict_types = 1);

namespace App\Email;

/** A proforma invoice for a bank transfer was issued or is overdue, and we have its PDF. */
final readonly class SendTransferEmail
{
    /** @param string $dueOn as YYYY-MM-DD */
    public function __construct(
        public TransferNotice $notice,
        public string $paymentId,
        public string $proformaNumber,
        public string $pdfPath,
        public string $dueOn,
        public string $iban,
        public string $bic,
        public string $variableSymbol,
        public string $fakturoidUrl,
    )
    {
    }
}
