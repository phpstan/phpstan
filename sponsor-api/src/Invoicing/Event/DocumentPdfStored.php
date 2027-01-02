<?php declare(strict_types = 1);

namespace App\Invoicing\Event;

use Patchlevel\EventSourcing\Attribute\Event;

/** We have our own copy of the PDF, for the email and the portal. */
#[Event('invoice.pdf_stored')]
final readonly class DocumentPdfStored
{
    public function __construct(public int $fakturoidId, public string $path)
    {
    }
}
