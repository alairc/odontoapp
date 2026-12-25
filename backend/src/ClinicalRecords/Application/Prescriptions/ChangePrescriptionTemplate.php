<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Prescriptions;

use OdontoApp\ClinicalRecords\Domain\Prescriptions\PrescriptionTemplateRepository;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Replaces the fields of a prescription template, as left on screen, with
 * catalog.manage (RN-PRO-040). Prescriptions already written do not change.
 *
 * @phpstan-import-type PrescriptionTemplateData from PrescriptionTemplateView
 */
#[RequiresPermission(PrescriptionTemplateRules::MANAGE)]
final readonly class ChangePrescriptionTemplate
{
    public function __construct(
        private Authorizer $authorizer,
        private PrescriptionTemplateRules $rules,
        private PrescriptionTemplateRepository $templates,
        private TransactionManager $transactions,
        private AuditTrail $audit,
    ) {}

    /**
     * @return PrescriptionTemplateData
     *
     * @throws DomainException FORBIDDEN, PRESCRIPTION_TEMPLATE_NOT_FOUND, VERSION_CONFLICT or VALIDATION_FAILED with every broken field
     */
    public function handle(Actor $actor, Uuid $templateId, int $version, PrescriptionTemplateInput $input): array
    {
        $this->authorizer->check($actor, new Permission(PrescriptionTemplateRules::MANAGE));

        return $this->transactions->transactional(function () use ($actor, $templateId, $version, $input): array {
            $template = $this->templates->get($templateId);
            $fields = $this->rules->validate($templateId, $input);
            $template->change($version, $fields->name, $fields->use, $fields->concentration, $fields->presentation, $fields->posology, $fields->description);
            $this->templates->save($template);

            $this->audit->record(new AuditEntry('clinical.prescription_template_changed', 'clinical.prescription_template', $template->id(), $actor->userId, [
                'name' => $template->name()->value,
                'use' => $template->use()->value,
            ]));

            return PrescriptionTemplateView::of($template);
        });
    }
}
