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

    public function find(string $id): ?PortalInvoice
    {
        /** @var array{id: string, sponsor_id: ?string, total: ?int, paid_on: ?string, number: ?string, pdf_path: ?string, credited_payment_id: ?string, due_on: ?string}|false $row */
        $row = $this->connection->fetchAssociative('SELECT * FROM portal_invoice WHERE id = ?', [$id]);

        return $row === false ? null : new PortalInvoice($row['id'], $row['sponsor_id'], $row['total'], $row['paid_on'], $row['number'], $row['pdf_path'], $row['credited_payment_id'], $row['due_on']);
    }

    /** @return list<InvoiceResponse> the latest first */
    public function findBySponsor(SponsorId $sponsorId): array
    {
        /** @var list<array{id: string, number: string, paid_on: string, total: int, pdf_path: ?string, credited_payment_id: ?string}> $rows */
        $rows = $this->connection->fetchAllAssociative(
            'SELECT * FROM portal_invoice WHERE ' . self::LISTED . ' ORDER BY paid_on DESC, number DESC',
            [$sponsorId->toString()],
        );

        return array_map(
            static fn (array $row) => new InvoiceResponse(
                $row['id'],
                $row['number'],
                $row['paid_on'],
                $row['total'],
                $row['pdf_path'] !== null,
                $row['credited_payment_id'] !== null,
            ),
            $rows,
        );
    }

    /** @return ?array{number: string, pdf_path: string, is_credit_note: bool} null when the sponsor has no such invoice, or we do not have its PDF yet */
    public function findPdf(SponsorId $sponsorId, string $id): ?array
    {
        /** @var array{number: string, pdf_path: string, is_credit_note: bool}|false $row */
        $row = $this->connection->fetchAssociative(
            'SELECT number, pdf_path, credited_payment_id IS NOT NULL AS is_credit_note FROM portal_invoice WHERE ' . self::LISTED . ' AND id = ? AND pdf_path IS NOT NULL',
            [$sponsorId->toString(), $id],
        );

        return $row === false ? null : $row;
    }

    /** @return ?string when the oldest unpaid proforma invoice is due, as YYYY-MM-DD */
    public function findDueOn(SponsorId $sponsorId): ?string
    {
        /** @var ?string */
        return $this->connection->fetchOne('SELECT MIN(due_on) FROM portal_invoice WHERE sponsor_id = ? AND paid_on IS NULL', [$sponsorId->toString()]);
    }

    public function save(PortalInvoice $invoice): void
    {
        $row = [
            'id' => $invoice->id,
            'sponsor_id' => $invoice->sponsorId,
            'total' => $invoice->total,
            'paid_on' => $invoice->paidOn,
            'number' => $invoice->number,
            'pdf_path' => $invoice->pdfPath,
            'credited_payment_id' => $invoice->creditedPaymentId,
            'due_on' => $invoice->dueOn,
        ];
        if ($this->connection->update('portal_invoice', $row, ['id' => $invoice->id]) === 0) {
            $this->connection->insert('portal_invoice', $row);
        }
    }

    public function forgetPayment(string $paymentId): void
    {
        $this->connection->update('portal_invoice', ['sponsor_id' => null, 'total' => null, 'paid_on' => null, 'due_on' => null], ['id' => $paymentId]);
    }

    public function forgetInvoice(string $paymentId): void
    {
        $this->connection->update('portal_invoice', ['number' => null, 'pdf_path' => null], ['id' => $paymentId]);
        $this->connection->delete('portal_invoice', ['credited_payment_id' => $paymentId]);
    }
}
