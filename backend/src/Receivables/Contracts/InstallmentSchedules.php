<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Contracts;

use OdontoApp\Shared\Domain\Error\DomainException;

/**
 * The installment rules of the financial module (PRD-006 §3.1), for the plan
 * approval (RN-PLA-021): the proposal (RN-FIN-001, RN-FIN-002) and the check
 * of the installments the user confirmed (RN-FIN-003 to RN-FIN-006). Dates are
 * "Y-m-d" in the clinic; violations name the fields of the approval input.
 *
 * @phpstan-type InstallmentData array{number: int, amount_cents: int, due_date: string, payment_method: string}
 * @phpstan-type InstallmentInputData array{amount_cents: int|null, due_date: string|null, payment_method: string|null}
 */
interface InstallmentSchedules
{
    /** The methods an installment may have, in the order of the screen (RN-FIN-005). */
    public const array PAYMENT_METHODS = ['cash', 'credit_card', 'debit_card', 'pix', 'transfer', 'boleto', 'check'];

    /** How a printed document names each method (RN-FIN-005). */
    public const array PAYMENT_METHOD_LABELS = [
        'cash' => 'Dinheiro',
        'credit_card' => 'Cartão de crédito',
        'debit_card' => 'Cartão de débito',
        'pix' => 'PIX',
        'transfer' => 'Transferência',
        'boleto' => 'Boleto',
        'check' => 'Cheque',
    ];

    /**
     * The even split of the value, falling due monthly from the first due date
     * (today when null), all with the plan's method.
     *
     * @return list<InstallmentData>
     *
     * @throws DomainException VALIDATION_FAILED with every broken field
     */
    public function propose(int $totalCents, ?int $count, ?string $firstDueDate, ?string $paymentMethod, bool $downPayment): array;

    /**
     * The installments as typed, each one with the plan's method unless it has its own.
     *
     * @param  list<InstallmentInputData>  $installments
     * @return list<InstallmentData>
     *
     * @throws DomainException VALIDATION_FAILED with every broken field
     */
    public function check(int $totalCents, array $installments, ?string $paymentMethod, bool $downPayment): array;
}
