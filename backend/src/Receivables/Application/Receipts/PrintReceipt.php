<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Application\Receipts;

use OdontoApp\Clinics\Contracts\Documents\ClinicDocumentHeaders;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Patients\Contracts\ClinicPatients;
use OdontoApp\Receivables\Application\Accounts\AccountsDesk;
use OdontoApp\Receivables\Application\Receipts\Port\ReceiptSheets;
use OdontoApp\Receivables\Contracts\InstallmentSchedules;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Application\Documents\DocumentRenderer;
use OdontoApp\Shared\Application\Documents\Letterhead;
use OdontoApp\Shared\Application\Documents\PrintedDocument;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Domain\Document\DocumentText;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\TreatmentPlans\Contracts\Permissions as PlansPermissions;

/**
 * The receipt of a payment, with plans.view (RN-FIN-016, D-088): the
 * patient with the CPF ("não informado" without one) and, for a minor, the
 * legal guardian on record; the amount in figures and in words, the day,
 * the method, the plan and the installment, all from the payment; the
 * clinic's header and its contractor (legal name and CNPJ or CPF) as they
 * are now. The clinic signs; no CRO. A reversed payment has no receipt.
 * Printing is audited, without the content (RN-GER-009).
 */
#[RequiresPermission(PlansPermissions::PLANS_VIEW)]
final readonly class PrintReceipt
{
    public function __construct(
        private Authorizer $authorizer,
        private AccountsDesk $desk,
        private ClinicPatients $patients,
        private ClinicDocumentHeaders $headers,
        private TenantContext $tenant,
        private ReceiptSheets $sheets,
        private DocumentRenderer $renderer,
        private AuditTrail $audit,
        private Clock $clock,
    ) {}

    /**
     * @throws DomainException FORBIDDEN, PLAN_INSTALLMENTS_NOT_FOUND, PAYMENT_NOT_FOUND, PAYMENT_REVERSED,
     *                         FILE_STORAGE_UNAVAILABLE or DOCUMENT_RENDERER_UNAVAILABLE
     */
    public function handle(Actor $actor, Uuid $planId, Uuid $paymentId): PrintedDocument
    {
        $this->authorizer->check($actor, new Permission(PlansPermissions::PLANS_VIEW));

        $account = $this->desk->get($planId);
        [$installment, $payment] = $account->payment($paymentId);

        if ($payment->isReversed()) {
            throw DomainException::businessRule('PAYMENT_REVERSED', 'Pagamento estornado não tem recibo.');
        }

        $payer = $this->patients->receiptPayer($account->patientId(), $this->clock->today())
            ?? throw DomainException::notFound('PLAN_INSTALLMENTS_NOT_FOUND', 'Este plano não tem parcelas.');
        $clinicId = $this->tenant->clinicId();
        $header = $this->headers->header($clinicId);
        $paidOn = $payment->paidOn->format('Y-m-d');
        $amount = DocumentText::brl($payment->amount->cents);
        $method = InstallmentSchedules::PAYMENT_METHOD_LABELS[$payment->method->value] ?? $payment->method->value;
        $count = count($account->installments());

        $sheet = new ReceiptSheet(
            new Letterhead($header->tradeName, $header->address->line(), $header->commercialPhone, $this->headers->logo($clinicId)?->dataUri()),
            $amount,
            "Recebemos de {$payer['name']}, CPF ".($payer['cpf'] ?? 'não informado').", a quantia de {$amount} ("
                .DocumentText::amountInWords($payment->amount->cents).'), referente ao plano de tratamento nº '.$account->planNumber()
                .", parcela {$installment->number} de {$count}, paga em ".DocumentText::date($paidOn)." por {$method}.",
            $payer['minor'] && $payer['guardian_name'] !== null
                ? "Paciente menor de idade. Responsável legal: {$payer['guardian_name']}, CPF ".($payer['guardian_cpf'] ?? 'não informado').'.'
                : null,
            $header->tradeName,
            $this->headers->issuer($clinicId)->line(),
            $header->address->city.', '.DocumentText::date($paidOn),
        );

        $document = new PrintedDocument(
            $this->renderer->render($this->sheets->receipt($sheet, $header->paperSize), $header->paperSize),
            "recibo-{$account->planNumber()}-parcela-{$installment->number}-{$paidOn}.pdf",
        );

        $this->audit->record(new AuditEntry('receivables.receipt_printed', 'receivables.payment', $payment->id, $actor->userId, [
            'plan_id' => $account->id()->value,
            'patient_id' => $account->patientId()->value,
        ]));

        return $document;
    }
}
