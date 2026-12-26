<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Application\Plans;

use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\TreatmentPlans\Contracts\Permissions;
use OdontoApp\TreatmentPlans\Domain\Plans\TreatmentPlanRepository;

/**
 * Changes a budget freely, by its responsible or with plans.edit_any
 * (RN-PLA-020, RN-PLA-031, RN-IAM-025): terms, table (RN-PLA-015) and items.
 * A new responsible needs plans.change_responsible and is audited (RN-PLA-032).
 *
 * @phpstan-import-type PlanData from PlanView
 */
#[RequiresPermission(Permissions::PLANS_EDIT_ANY)]
final readonly class ChangePlan
{
    public function __construct(
        private Authorizer $authorizer,
        private PlansDesk $desk,
        private TreatmentPlanRepository $plans,
        private TransactionManager $transactions,
        private AuditTrail $audit,
        private Clock $clock,
    ) {}

    /**
     * @return PlanData
     *
     * @throws DomainException PLAN_NOT_FOUND, FORBIDDEN, VERSION_CONFLICT, PLAN_NOT_DRAFT
     *                         or VALIDATION_FAILED with every broken field
     */
    public function handle(Actor $actor, Uuid $planId, int $version, PlanInput $input): array
    {
        return $this->transactions->transactional(function () use ($actor, $planId, $version, $input): array {
            $plan = $this->desk->get($planId);
            $this->authorizer->check($actor, new Permission(Permissions::PLANS_EDIT_ANY), $plan);
            $plan->assertVersion($version);
            $before = $plan->terms()->responsibleId;

            [$terms, $items] = $this->desk->read($actor, $input, $plan);
            $plan->change($version, $terms, $items, $actor->userId, $this->clock->now());
            $this->plans->save($plan);

            if (! $before->equals($terms->responsibleId)) {
                $this->audit->record(new AuditEntry('treatment.plan_responsible_changed', 'treatment.plan', $plan->id(), $actor->userId, [
                    'patient_id' => $plan->patientId()->value,
                    'from' => $before->value,
                    'to' => $terms->responsibleId->value,
                ]));
            }

            $this->audit->record(new AuditEntry('treatment.plan_changed', 'treatment.plan', $plan->id(), $actor->userId, [
                'patient_id' => $plan->patientId()->value,
                'total_cents' => $plan->total()->cents,
            ]));

            return $this->desk->view($plan, $actor);
        });
    }
}
