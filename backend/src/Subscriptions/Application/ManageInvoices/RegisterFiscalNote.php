<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Application\ManageInvoices;

use DateTimeImmutable;
use OdontoApp\Shared\Application\Authorization\OperatorGate;
use OdontoApp\Shared\Application\Authorization\RequiresOperator;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\ValueObject\FreeText;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Contracts\Accounts\FiscalFileData;
use OdontoApp\Subscriptions\Contracts\Accounts\FiscalNoteData;
use OdontoApp\Subscriptions\Domain\Invoice\FiscalFileKind;
use OdontoApp\Subscriptions\Domain\Invoice\FiscalNote;
use OdontoApp\Subscriptions\Domain\Invoice\Invoice;
use OdontoApp\Subscriptions\Domain\ValueObject\TrialPeriod;
use Throwable;

/**
 * Records the NFS-e issued out of the system (RN-ASS-057): number, date, PDF
 * and XML. Again on the same invoice, it corrects the note; a file not sent
 * stays the one there was.
 */
#[RequiresOperator]
final readonly class RegisterFiscalNote
{
    public function __construct(
        private InvoiceDesk $desk,
        private FiscalFiles $files,
        private OperatorGate $operators,
    ) {}

    /**
     * @throws DomainException OPERATOR_REQUIRED, VALIDATION_FAILED, CLINIC_NOT_FOUND, INVOICE_NOT_FOUND, INVOICE_CANCELLED,
     *                         FISCAL_NOTE_DATE_IN_FUTURE or FILE_STORAGE_UNAVAILABLE
     */
    public function handle(Uuid $clinicId, Uuid $invoiceId, FiscalNoteData $data): void
    {
        $operator = $this->operators->operatorId();
        $violations = new Violations;
        $number = $violations->collect('number', static fn (): FreeText => new FreeText($data->number, FiscalNote::NUMBER_MAX));
        $issuedOn = $violations->collect('issued_on', static fn (): DateTimeImmutable => InvoiceDesk::day($data->issuedOn, 'FISCAL_NOTE_DATE_INVALID', 'Informe a data da nota.'));
        $pdf = $violations->collect('pdf', static fn (): ?FiscalFileData => $data->pdf === null ? null : FiscalFiles::check($data->pdf, FiscalFileKind::Pdf));
        $xml = $violations->collect('xml', static fn (): ?FiscalFileData => $data->xml === null ? null : FiscalFiles::check($data->xml, FiscalFileKind::Xml));
        $violations->throwIfAny();

        /** @var FreeText $number */
        /** @var DateTimeImmutable $issuedOn */
        $stored = [];
        $replaced = [];

        try {
            $this->desk->change($clinicId, $invoiceId, $operator, 'fiscal_note_registered', function (Invoice $invoice, DateTimeImmutable $now) use ($clinicId, $number, $issuedOn, $pdf, $xml, &$stored, &$replaced): array {
                if ($issuedOn > TrialPeriod::day($now)) {
                    $message = 'A data da nota não pode ser futura.';

                    throw DomainException::businessRule('FISCAL_NOTE_DATE_IN_FUTURE', $message, new Violation('FISCAL_NOTE_DATE_IN_FUTURE', $message, 'issued_on'));
                }

                $ids = ['pdf' => $invoice->fiscalNote()?->pdf, 'xml' => $invoice->fiscalNote()?->xml];
                // Checked before anything is stored; the files come next.
                $invoice->registerFiscalNote(new FiscalNote($number, $issuedOn, $ids['pdf'], $ids['xml']));

                foreach ([[FiscalFileKind::Pdf, $pdf], [FiscalFileKind::Xml, $xml]] as [$kind, $file]) {
                    if ($file !== null) {
                        $replaced = [...$replaced, ...array_filter([$ids[$kind->value]])];
                        $stored[] = $ids[$kind->value] = $this->files->store($clinicId, $file, $kind);
                    }
                }

                $invoice->registerFiscalNote(new FiscalNote($number, $issuedOn, $ids['pdf'], $ids['xml']));

                return ['note_number' => $number->value, 'pdf' => $ids['pdf'] !== null, 'xml' => $ids['xml'] !== null];
            });
        } catch (Throwable $error) {
            $this->files->forget($clinicId, ...$stored);

            throw $error;
        }

        $this->files->forget($clinicId, ...$replaced);
    }
}
