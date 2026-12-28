<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Contracts;

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * What the financial module knows of a plan's account, for the changes of an
 * approved plan in TreatmentPlans (RN-PLA-033, RN-PLA-041), read in the same
 * transaction, and for its PDF (RN-PLA-022), and for the removal of a patient
 * in Patients (RN-PAC-031). By plan, they answer null while the account was
 * not opened yet.
 *
 * @phpstan-type AmendedInstallmentData array{number: int, amount_cents: int, due_date: string, payment_method: string, paid_cents: int, status: string}
 * @phpstan-type AmendmentData array{paid_cents: int, before: list<AmendedInstallmentData>, after: list<AmendedInstallmentData>}
 */
interface PlanAccounts
{
    /**
     * The plans of the patient with installments still to receive, by
     * approval: who owes is not removed (RN-PAC-031). A cancelled plan has none.
     *
     * @return list<array{plan_id: string, number: string, open_installments: int}>
     */
    public function withOpenInstallments(Uuid $patientId): array;

    /**
     * The installments of the plan as they are now, cancelled ones included,
     * for the PDF of an approved plan (RN-PLA-022, D-088).
     *
     * @return list<AmendedInstallmentData>|null
     */
    public function installments(Uuid $planId): ?array;

    /** What was paid for the plan, reversed payments left out (RN-FIN-021). */
    public function paidCents(Uuid $planId): ?int;

    /**
     * The installments before and after an amendment to the value given
     * (RN-PLA-033), nothing saved. The due date ("Y-m-d") and the method of a
     * new installment count only when every installment is paid.
     *
     * @return AmendmentData|null
     *
     * @throws DomainException ACCOUNT_CANCELLED, or VALIDATION_FAILED with AMENDMENT_BELOW_PAID (items),
     *                         AMENDMENT_DUE_DATE_REQUIRED or DATE_INVALID (new_installment.due_date)
     *                         or PAYMENT_METHOD_INVALID (new_installment.payment_method)
     */
    public function amendment(Uuid $planId, int $totalCents, ?string $newDueDate, ?string $newMethod): ?array;
}
