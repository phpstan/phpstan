<?php declare(strict_types = 1);

namespace App\Invoicing;

use App\Sponsor\SponsorId;
use Doctrine\DBAL\Connection;

final readonly class PortalInvoiceRepository
{
    private const string LISTED = 'sponsor_id = ? AND paid_on IS NOT NULL AND number IS NOT NULL';

    public function __construct(private Connection $connection)
    {
    }

    public function find(string $paymentId): ?PortalInvoice
    {
        /** @var array{payment_id: string, sponsor_id: ?string, total: ?int, paid_on: ?string, number: ?string, pdf_path: ?string}|false $row */
        $row = $this->connection->fetchAssociative('SELECT * FROM portal_invoice WHERE payment_id = ?', [$paymentId]);

        return $row === false ? null : new PortalInvoice($row['payment_id'], $row['sponsor_id'], $row['total'], $row['paid_on'], $row['number'], $row['pdf_path']);
    }

    /** @return list<InvoiceResponse> the latest first */
    public function findBySponsor(SponsorId $sponsorId): array
    {
        /** @var list<array{payment_id: string, number: string, paid_on: string, total: int, pdf_path: ?string}> $rows */
        $rows = $this->connection->fetchAllAssociative(
            'SELECT * FROM portal_invoice WHERE ' . self::LISTED . ' ORDER BY paid_on DESC, number DESC',
            [$sponsorId->toString()],
        );

        return array_map(
            static fn (array $row) => new InvoiceResponse($row['payment_id'], $row['number'], $row['paid_on'], $row['total'], $row['pdf_path'] !== null),
            $rows,
        );
    }

    /** @return ?array{number: string, pdf_path: string} null when the sponsor has no such invoice, or we do not have its PDF yet */
    public function findPdf(SponsorId $sponsorId, string $paymentId): ?array
    {
        /** @var array{number: string, pdf_path: string}|false $row */
        $row = $this->connection->fetchAssociative(
            'SELECT number, pdf_path FROM portal_invoice WHERE ' . self::LISTED . ' AND payment_id = ? AND pdf_path IS NOT NULL',
            [$sponsorId->toString(), $paymentId],
        );

        return $row === false ? null : $row;
    }

    public function save(PortalInvoice $invoice): void
    {
        $row = [
            'payment_id' => $invoice->paymentId,
            'sponsor_id' => $invoice->sponsorId,
            'total' => $invoice->total,
            'paid_on' => $invoice->paidOn,
            'number' => $invoice->number,
            'pdf_path' => $invoice->pdfPath,
        ];
        if ($this->connection->update('portal_invoice', $row, ['payment_id' => $invoice->paymentId]) === 0) {
            $this->connection->insert('portal_invoice', $row);
        }
    }

    public function forgetPayment(string $paymentId): void
    {
        $this->connection->update('portal_invoice', ['sponsor_id' => null, 'total' => null, 'paid_on' => null], ['payment_id' => $paymentId]);
    }

    public function forgetInvoice(string $paymentId): void
    {
        $this->connection->update('portal_invoice', ['number' => null, 'pdf_path' => null], ['payment_id' => $paymentId]);
    }
}
