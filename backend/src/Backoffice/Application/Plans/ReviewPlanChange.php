<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Plans;

use OdontoApp\Shared\Application\Authorization\OperatorGate;
use OdontoApp\Shared\Application\Authorization\RequiresOperator;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Contracts\Accounts\PlanChanges;

/** A request to change plans, with the warning of a limit below the use (RN-ASS-011). */
#[RequiresOperator]
final readonly class ReviewPlanChange
{
    public function __construct(
        private PlanChanges $changes,
        private OperatorGate $operators,
    ) {}

    /**
     * @throws DomainException OPERATOR_REQUIRED or PLAN_CHANGE_NOT_FOUND
     */
    public function handle(Uuid $requestId): PlanChangeReview
    {
        $this->operators->operatorId();
        $request = $this->changes->find($requestId)
            ?? throw DomainException::notFound('PLAN_CHANGE_NOT_FOUND', 'Pedido de troca de plano não encontrado.');

        return new PlanChangeReview($request, $this->changes->exceededLimits($request));
    }
}
