<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Invoices;

use OdontoApp\Backoffice\Application\Accounts\AccountAudit;
use OdontoApp\Shared\Application\Authorization\OperatorGate;
use OdontoApp\Shared\Application\Authorization\RequiresOperator;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountInvoices;
use OdontoApp\Subscriptions\Contracts\Accounts\FiscalNoteData;

/** Records the fiscal note of an invoice, with its files (RN-ASS-057). */
#[RequiresOperator]
final readonly class RegisterInvoiceFiscalNote
{
    public function __construct(
        private AccountInvoices $invoices,
        private AccountAudit $audit,
        private OperatorGate $operators,
    ) {}

    /**
     * @throws DomainException OPERATOR_REQUIRED, VALIDATION_FAILED, INVOICE_NOT_FOUND, INVOICE_CANCELLED,
     *                         FISCAL_NOTE_DATE_IN_FUTURE or FILE_STORAGE_UNAVAILABLE
     */
    public function handle(Uuid $clinicId, Uuid $invoiceId, FiscalNoteData $note, string $ip): void
    {
        $operator = $this->operators->operatorId();

        $this->invoices->registerFiscalNote($clinicId, $invoiceId, $note);
        $this->audit->record('backoffice.fiscal_note_registered', $operator, $ip, $clinicId, metadata: ['invoice_id' => $invoiceId->value, 'note_number' => $note->number]);
    }
}
