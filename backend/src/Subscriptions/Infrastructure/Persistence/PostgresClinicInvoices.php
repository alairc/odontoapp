<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Infrastructure\Persistence;

use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\JoinClause;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;
use OdontoApp\Subscriptions\Application\Port\ClinicInvoice;
use OdontoApp\Subscriptions\Application\Port\ClinicInvoices;
use OdontoApp\Subscriptions\Domain\Invoice\FiscalFileKind;
use OdontoApp\Subscriptions\Domain\Invoice\InvoiceStatus;
use stdClass;

/** The columns of the invoices the application may read, under RLS. */
final readonly class PostgresClinicInvoices implements ClinicInvoices
{
    public function __construct(private DatabaseManager $db) {}

    public function all(): array
    {
        $rows = $this->db->connection()->table(PostgresInvoiceRepository::TABLE.' as i')
            ->leftJoin(PostgresInvoiceRepository::PAYMENTS.' as p', static fn (JoinClause $join) => $join->on('p.invoice_id', '=', 'i.invoice_id')->whereNull('p.reversed_at'))
            ->orderByDesc('i.number')
            ->get(['i.invoice_id', 'i.number', 'i.plan_name', 'i.period_starts_on', 'i.period_ends_on', 'i.price_cents', 'i.discount_cents', 'i.issued_on', 'i.due_on', 'i.status',
                'i.fiscal_note_number', 'i.fiscal_note_issued_on', 'i.fiscal_note_pdf_id', 'i.fiscal_note_xml_id', 'p.paid_on'])
            ->all();

        return array_values(array_map(static fn (stdClass $row): ClinicInvoice => new ClinicInvoice(
            $row->invoice_id,
            $row->number,
            $row->plan_name,
            Timestamp::parse($row->period_starts_on),
            Timestamp::parse($row->period_ends_on),
            $row->price_cents - $row->discount_cents,
            Timestamp::parse($row->issued_on),
            Timestamp::parse($row->due_on),
            InvoiceStatus::from($row->status),
            Timestamp::parseNullable($row->paid_on),
            $row->fiscal_note_number,
            Timestamp::parseNullable($row->fiscal_note_issued_on),
            array_keys(array_filter(['pdf' => $row->fiscal_note_pdf_id, 'xml' => $row->fiscal_note_xml_id])),
        ), $rows));
    }

    public function fiscalFile(Uuid $invoiceId, FiscalFileKind $kind): ?array
    {
        $row = $this->db->connection()->table(PostgresInvoiceRepository::TABLE)
            ->where('invoice_id', $invoiceId->value)
            ->first(['fiscal_note_number', 'fiscal_note_pdf_id', 'fiscal_note_xml_id']);

        if (! $row instanceof stdClass) {
            return null;
        }

        $file = $kind === FiscalFileKind::Pdf ? $row->fiscal_note_pdf_id : $row->fiscal_note_xml_id;

        return $file === null ? null : ['file' => new Uuid($file), 'note' => $row->fiscal_note_number];
    }
}
