<?php declare(strict_types = 1);

namespace App\Invoicing;

use App\Access\SignedInSponsor;
use League\Flysystem\FilesystemOperator;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/** The portal links here, so the browser saves the file. */
#[AsController]
final readonly class InvoicePdfController
{
    public function __construct(private PortalInvoiceRepository $invoices, private FilesystemOperator $invoicesStorage)
    {
    }

    #[Route('/invoices/{id}/pdf', name: 'invoice_pdf', methods: ['GET'])]
    public function __invoke(#[CurrentUser] SignedInSponsor $sponsor, string $id): Response
    {
        $invoice = $this->invoices->findPdf($sponsor->id, $id) ?? throw new NotFoundHttpException('The sponsor has no such invoice.');

        return new Response($this->invoicesStorage->read($invoice['pdf_path']), headers: [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, sprintf('PHPStan-%s-%s.pdf', $invoice['is_credit_note'] ? 'credit-note' : 'invoice', $invoice['number'])),
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
