<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Templates;

use OdontoApp\ClinicalRecords\Domain\Templates\NoteTemplateCategory;
use OdontoApp\ClinicalRecords\Domain\Templates\NoteTemplateRepository;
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
 * Creates a category of evolution templates, with catalog.manage (RN-PRO-003).
 *
 * @phpstan-import-type NoteTemplateData from NoteTemplateView
 */
#[RequiresPermission(NoteTemplateRules::MANAGE)]
final readonly class CreateNoteTemplateCategory
{
    public function __construct(
        private Authorizer $authorizer,
        private NoteTemplateRules $rules,
        private NoteTemplateRepository $templates,
        private TransactionManager $transactions,
        private TenantContext $tenant,
        private AuditTrail $audit,
        private Clock $clock,
    ) {}

    /**
     * @param  list<mixed>  $phrases
     * @return NoteTemplateData
     *
     * @throws DomainException FORBIDDEN, VALIDATION_FAILED with every broken field, or TEMPLATE_PHRASES_LIMIT
     */
    public function handle(Actor $actor, ?string $name, array $phrases): array
    {
        $this->authorizer->check($actor, new Permission(NoteTemplateRules::MANAGE));

        $id = Uuid::generate($this->clock);
        [$categoryName, $texts] = $this->rules->validate($id, $name, $phrases);
        $category = NoteTemplateCategory::create($id, $this->tenant->clinicId(), $categoryName, $texts);

        return $this->transactions->transactional(function () use ($actor, $category): array {
            $this->templates->save($category);

            $this->audit->record(new AuditEntry('clinical.template_category_created', 'clinical.note_template_category', $category->id(), $actor->userId, [
                'name' => $category->name()->value,
            ]));

            return NoteTemplateView::of($category);
        });
    }
}
