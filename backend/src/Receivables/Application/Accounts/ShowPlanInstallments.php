<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Application\Accounts;

use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Patients\Contracts\ClinicPatients;
use OdontoApp\Receivables\Domain\Accounts\PlanAccountRepository;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\TreatmentPlans\Contracts\Permissions as PlansPermissions;

/**
 * The installments of an approved plan, with plans.view (RN-PLA-005). A plan
 * not approved yet, another clinic's or a removed patient's answers 404
 * (ADR-0004).
 *
 * @phpstan-import-type AccountData from InstallmentsView
 */
#[RequiresPermission(PlansPermissions::PLANS_VIEW)]
final readonly class ShowPlanInstallments
{
    public function __construct(
        private Authorizer $authorizer,
        private PlanAccountRepository $accounts,
        private ClinicPatients $patients,
        private Clock $clock,
    ) {}

    /**
     * @return AccountData
     *
     * @throws DomainException FORBIDDEN or PLAN_INSTALLMENTS_NOT_FOUND
     */
    public function handle(Actor $actor, Uuid $planId): array
    {
        $this->authorizer->check($actor, new Permission(PlansPermissions::PLANS_VIEW));
        $account = $this->accounts->find($planId);

        if ($account === null || ! $this->patients->isActivePatient($account->patientId())) {
            throw DomainException::notFound('PLAN_INSTALLMENTS_NOT_FOUND', 'Este plano não tem parcelas.');
        }

        return InstallmentsView::of($account, $this->clock->today());
    }
}
