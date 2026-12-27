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
 * What a patient owes, with plans.view (RN-PLA-005): per approved plan, the
 * open amount and whether it is settled (RN-FIN-021); in all, what is open
 * and overdue, and whether the patient is defaulting, with at least one
 * installment overdue (RN-FIN-020, RN-FIN-022). A removed patient or another
 * clinic's answers 404.
 *
 * @phpstan-type PlanBalanceData array{plan_id: string, number: string, approved_on: string, total_cents: int, paid_cents: int, open_cents: int, overdue_cents: int, settled: bool, cancelled: bool}
 * @phpstan-type PatientBalanceData array{patient_id: string, open_cents: int, overdue_cents: int, overdue_installments: int, defaulting: bool, plans: list<PlanBalanceData>}
 */
#[RequiresPermission(PlansPermissions::PLANS_VIEW)]
final readonly class ShowPatientReceivables
{
    public function __construct(
        private Authorizer $authorizer,
        private PlanAccountRepository $accounts,
        private ClinicPatients $patients,
        private Clock $clock,
    ) {}

    /**
     * @return PatientBalanceData
     *
     * @throws DomainException FORBIDDEN or PATIENT_NOT_FOUND
     */
    public function handle(Actor $actor, Uuid $patientId): array
    {
        $this->authorizer->check($actor, new Permission(PlansPermissions::PLANS_VIEW));

        if (! $this->patients->isActivePatient($patientId)) {
            throw DomainException::notFound('PATIENT_NOT_FOUND', 'Paciente não encontrado.');
        }

        $today = $this->clock->today();
        $plans = [];
        $open = 0;
        $overdue = 0;
        $overdueInstallments = 0;

        foreach ($this->accounts->ofPatient($patientId) as $account) {
            $planOverdue = 0;

            foreach ($account->overdue($today) as $installment) {
                $planOverdue += $installment->balance()->cents;
                $overdueInstallments++;
            }

            $planOpen = $account->openAmount()->cents;
            $open += $planOpen;
            $overdue += $planOverdue;
            $plans[] = [
                'plan_id' => $account->id()->value,
                'number' => $account->planNumber(),
                'approved_on' => $account->approvedOn()->format('Y-m-d'),
                'total_cents' => $account->total()->cents,
                'paid_cents' => $account->paid()->cents,
                'open_cents' => $planOpen,
                'overdue_cents' => $planOverdue,
                'settled' => $account->isSettled(),
                'cancelled' => $account->cancellation() !== null,
            ];
        }

        return [
            'patient_id' => $patientId->value,
            'open_cents' => $open,
            'overdue_cents' => $overdue,
            'overdue_installments' => $overdueInstallments,
            'defaulting' => $overdueInstallments > 0,
            'plans' => $plans,
        ];
    }
}
