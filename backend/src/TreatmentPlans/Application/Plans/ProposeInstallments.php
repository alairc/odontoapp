<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Application\Plans;

use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Receivables\Contracts\InstallmentSchedules;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\TreatmentPlans\Contracts\Permissions;

/**
 * The installments the approval screen starts from (RN-FIN-001, RN-FIN-002):
 * the plan's value split evenly, falling due monthly. Nothing is stored.
 *
 * @phpstan-import-type InstallmentData from InstallmentSchedules
 */
#[RequiresPermission(Permissions::PLANS_VIEW)]
final readonly class ProposeInstallments
{
    public function __construct(
        private Authorizer $authorizer,
        private PlansDesk $desk,
        private InstallmentSchedules $schedules,
    ) {}

    /**
     * @return array{total_cents: int, installments: list<InstallmentData>}
     *
     * @throws DomainException FORBIDDEN, PLAN_NOT_FOUND or VALIDATION_FAILED with every broken field
     */
    public function handle(Actor $actor, Uuid $planId, ?int $count, ?string $firstDueDate, ?string $paymentMethod): array
    {
        $this->authorizer->check($actor, new Permission(Permissions::PLANS_VIEW));
        $total = $this->desk->get($planId)->total()->cents;

        return [
            'total_cents' => $total,
            'installments' => $this->schedules->propose($total, $count, $firstDueDate, $paymentMethod, false),
        ];
    }
}
