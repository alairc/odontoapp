<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Application\Plans;

use OdontoApp\Clinics\Contracts\Documents\ClinicDocumentHeaders;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\IdentityAccess\Contracts\Members\ClinicProfessionals;
use OdontoApp\Patients\Contracts\ClinicPatients;
use OdontoApp\Receivables\Contracts\InstallmentSchedules;
use OdontoApp\Receivables\Contracts\PlanAccounts;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Application\Documents\DocumentRenderer;
use OdontoApp\Shared\Application\Documents\Letterhead;
use OdontoApp\Shared\Application\Documents\PrintedDocument;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Domain\Document\DocumentText;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\TreatmentPlans\Application\Documents\Port\QuoteSheets;
use OdontoApp\TreatmentPlans\Application\Documents\QuoteInstallment;
use OdontoApp\TreatmentPlans\Application\Documents\QuoteLine;
use OdontoApp\TreatmentPlans\Application\Documents\QuoteSheet;
use OdontoApp\TreatmentPlans\Application\Documents\QuoteTexts;
use OdontoApp\TreatmentPlans\Contracts\Permissions;
use OdontoApp\TreatmentPlans\Domain\Plans\DiscountKind;
use OdontoApp\TreatmentPlans\Domain\Plans\ItemStatus;
use OdontoApp\TreatmentPlans\Domain\Plans\PlanItem;
use OdontoApp\TreatmentPlans\Domain\Plans\PlanStatus;
use OdontoApp\TreatmentPlans\Domain\Plans\TreatmentPlan;

/**
 * The PDF of a plan, with plans.view (RN-PLA-022, D-088). A draft or refused
 * plan prints as a quote, with the validity and the payment terms typed for
 * the print only (split as the approval would, RN-FIN-001), or "À vista"
 * when none is typed; an approved plan prints its installments as they are.
 * The clinic and the patient are printed as they are now (no "issue"); the
 * responsible's CRO/UF goes when there is one, never required. The patient
 * signs on the paper. Printing is audited, without the content (RN-GER-009).
 *
 * @phpstan-import-type InstallmentData from InstallmentSchedules
 */
#[RequiresPermission(Permissions::PLANS_VIEW)]
final readonly class PrintQuote
{
    public function __construct(
        private Authorizer $authorizer,
        private PlansDesk $desk,
        private ClinicPatients $patients,
        private ClinicProfessionals $users,
        private InstallmentSchedules $schedules,
        private PlanAccounts $accounts,
        private ClinicDocumentHeaders $headers,
        private TenantContext $tenant,
        private QuoteSheets $sheets,
        private DocumentRenderer $renderer,
        private AuditTrail $audit,
    ) {}

    /**
     * @throws DomainException FORBIDDEN, PLAN_NOT_FOUND, VALIDATION_FAILED (the terms typed),
     *                         FILE_STORAGE_UNAVAILABLE or DOCUMENT_RENDERER_UNAVAILABLE
     */
    public function handle(Actor $actor, Uuid $planId, ?int $count, ?string $firstDueDate, ?string $paymentMethod): PrintedDocument
    {
        $this->authorizer->check($actor, new Permission(Permissions::PLANS_VIEW));

        $plan = $this->desk->get($planId);
        $quote = $plan->status() === PlanStatus::Draft || $plan->status() === PlanStatus::Refused;
        $installments = $quote
            ? $this->proposed($plan, $count, $firstDueDate, $paymentMethod)
            : $this->approved($plan);

        $patientName = $this->patients->activeNames([$plan->patientId()])[$plan->patientId()->value]
            ?? throw DomainException::notFound('PLAN_NOT_FOUND', 'Plano não encontrado.');
        $clinicId = $this->tenant->clinicId();
        $header = $this->headers->header($clinicId);
        $terms = $plan->terms();
        $date = $terms->planDate->format('Y-m-d');
        $discount = $terms->discount;
        $number = (string) $plan->number();

        $sheet = new QuoteSheet(
            new Letterhead($header->tradeName, $header->address->line(), $header->commercialPhone, $this->headers->logo($clinicId)?->dataUri()),
            $quote ? 'ORÇAMENTO' : 'PLANO DE TRATAMENTO',
            $number,
            $patientName,
            DocumentText::date($date),
            $this->responsible($terms->responsibleId),
            array_map(static fn (PlanItem $item): QuoteLine => new QuoteLine(
                $item->description->value,
                QuoteTexts::place($item->place),
                $item->quantity->value,
                DocumentText::brl($item->unitPrice->amount->cents),
                DocumentText::brl($item->total()->cents),
                $plan->itemStatus($item) === ItemStatus::Cancelled,
            ), $plan->items()),
            DocumentText::brl($plan->subtotal()->cents),
            match ($discount?->kind) {
                null => null,
                DiscountKind::Percent => 'Desconto ('.QuoteTexts::percent($discount->value).')',
                DiscountKind::Amount => 'Desconto',
            },
            $discount === null ? null : DocumentText::brl($plan->discountAmount()->cents),
            DocumentText::brl($plan->total()->cents),
            $quote ? 'Condições de pagamento propostas' : 'Condições de pagamento',
            $installments,
            $installments === [] ? $this->withoutInstallments($plan) : null,
            $quote ? "Validade: {$terms->validityDays} dias, até ".DocumentText::date($plan->validUntil()->format('Y-m-d')).'.' : null,
            $terms->notes?->value,
            $header->address->city.', '.DocumentText::date($date),
        );

        $document = new PrintedDocument(
            $this->renderer->render($this->sheets->quote($sheet, $header->paperSize), $header->paperSize),
            ($quote ? 'orcamento-' : 'plano-')."{$number}.pdf",
        );

        $this->audit->record(new AuditEntry('treatment.plan_printed', 'treatment.plan', $plan->id(), $actor->userId, [
            'patient_id' => $plan->patientId()->value,
            'status' => $plan->status()->value,
        ]));

        return $document;
    }

    /**
     * The terms typed for the print, split as the approval would (RN-FIN-001,
     * RN-FIN-002); none typed is a cash payment.
     *
     * @return list<QuoteInstallment>
     *
     * @throws DomainException VALIDATION_FAILED with every broken field
     */
    private function proposed(TreatmentPlan $plan, ?int $count, ?string $firstDueDate, ?string $paymentMethod): array
    {
        if ($count === null && $firstDueDate === null && $paymentMethod === null) {
            return [];
        }

        return array_map(
            static fn (array $line): QuoteInstallment => self::installment($line['number'], $line['due_date'], $line['amount_cents'], $line['payment_method'], false),
            $this->schedules->propose($plan->total()->cents, $count, $firstDueDate, $paymentMethod, false),
        );
    }

    /**
     * The installments of an approved plan as the financial module has them;
     * none while its account is not open yet.
     *
     * @return list<QuoteInstallment>
     */
    private function approved(TreatmentPlan $plan): array
    {
        return array_map(
            static fn (array $line): QuoteInstallment => self::installment($line['number'], $line['due_date'], $line['amount_cents'], $line['payment_method'], $line['status'] === 'cancelled'),
            $this->accounts->installments($plan->id()) ?? [],
        );
    }

    /**
     * "À vista: R$ 300,00" for a quote without terms; for an approved plan
     * whose account is not open yet, the terms of the approval.
     */
    private function withoutInstallments(TreatmentPlan $plan): string
    {
        $approval = $plan->approval();

        if ($approval === null) {
            return 'À vista: '.DocumentText::brl($plan->total()->cents);
        }

        $method = InstallmentSchedules::PAYMENT_METHOD_LABELS[$approval->paymentMethod] ?? $approval->paymentMethod;

        return ($approval->installmentsCount === 1 ? '1 parcela' : "{$approval->installmentsCount} parcelas").", {$method}, total de ".DocumentText::brl($plan->total()->cents).'.';
    }

    private static function installment(int $number, string $dueDate, int $cents, string $method, bool $cancelled): QuoteInstallment
    {
        return new QuoteInstallment(
            "{$number}ª",
            DocumentText::date($dueDate),
            DocumentText::brl($cents),
            InstallmentSchedules::PAYMENT_METHOD_LABELS[$method] ?? $method,
            $cancelled,
        );
    }

    /** "Maria Teles · CRO-SP 12345", or only the name without a CRO. */
    private function responsible(Uuid $responsibleId): string
    {
        $license = $this->users->licenseOf($responsibleId);

        if ($license !== null) {
            return "{$license->name} · {$license->label()}";
        }

        return $this->users->names([$responsibleId])[$responsibleId->value] ?? '—';
    }
}
