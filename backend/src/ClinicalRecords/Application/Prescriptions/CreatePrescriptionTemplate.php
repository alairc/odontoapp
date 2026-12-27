<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Prescriptions;

use OdontoApp\ClinicalRecords\Domain\Prescriptions\PrescriptionTemplate;
use OdontoApp\ClinicalRecords\Domain\Prescriptions\PrescriptionTemplateRepository;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Creates a prescription template, with catalog.manage (RN-PRO-040).
 *
 * @phpstan-import-type PrescriptionTemplateData from PrescriptionTemplateView
 */
#[RequiresPermission(PrescriptionTemplateRules::MANAGE)]
final readonly class CreatePrescriptionTemplate
{
    public function __construct(
        private Authorizer $authorizer,
        private PrescriptionTemplateRules $rules,
        private PrescriptionTemplateRepository $templates,
        private TransactionManager $transactions,
        private TenantContext $tenant,
        private AuditTrail $audit,
        private Clock $clock,
    ) {}

    /**
     * @return PrescriptionTemplateData
     *
     * @throws DomainException FORBIDDEN or VALIDATION_FAILED with every broken field
     */
    public function handle(Actor $actor, PrescriptionTemplateInput $input): array
    {
        $this->authorizer->check($actor, new Permission(PrescriptionTemplateRules::MANAGE));

        $id = Uuid::generate($this->clock);
        $fields = $this->rules->validate($id, $input);
        $template = PrescriptionTemplate::create(
            $id,
            $this->tenant->clinicId(),
            $fields->name,
            $fields->use,
            $fields->concentration,
            $fields->presentation,
            $fields->posology,
            $fields->description,
        );

        return $this->transactions->transactional(function () use ($actor, $template): array {
            $this->templates->save($template);

            $this->audit->record(new AuditEntry('clinical.prescription_template_created', 'clinical.prescription_template', $template->id(), $actor->userId, [
                'name' => $template->name()->value,
                'use' => $template->use()->value,
            ]));

            return PrescriptionTemplateView::of($template);
        });
    }
}
