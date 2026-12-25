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
 * Removes a prescription template for good, with catalog.manage (RN-PRO-040,
 * D-085): it is a catalog, and the prescriptions that used it keep their copy.
 */
#[RequiresPermission(PrescriptionTemplateRules::MANAGE)]
final readonly class RemovePrescriptionTemplate
{
    public function __construct(
        private Authorizer $authorizer,
        private PrescriptionTemplateRepository $templates,
        private TransactionManager $transactions,
        private AuditTrail $audit,
    ) {}

    /**
     * @throws DomainException FORBIDDEN, PRESCRIPTION_TEMPLATE_NOT_FOUND or VERSION_CONFLICT
     */
    public function handle(Actor $actor, Uuid $templateId, int $version): void
    {
        $this->authorizer->check($actor, new Permission(PrescriptionTemplateRules::MANAGE));

        $this->transactions->transactional(function () use ($actor, $templateId, $version): void {
            $template = $this->templates->get($templateId);
            $template->assertVersion($version);
            $this->templates->remove($template);

            $this->audit->record(new AuditEntry('clinical.prescription_template_removed', 'clinical.prescription_template', $template->id(), $actor->userId, [
                'name' => $template->name()->value,
            ]));
        });
    }
}
