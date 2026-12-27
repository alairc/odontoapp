<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Templates;

use OdontoApp\ClinicalRecords\Domain\Templates\NoteTemplateRepository;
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
 * Renames a category and replaces its phrases, as left on screen, with
 * catalog.manage (RN-PRO-003). Recorded evolutions do not change.
 *
 * @phpstan-import-type NoteTemplateData from NoteTemplateView
 */
#[RequiresPermission(NoteTemplateRules::MANAGE)]
final readonly class ChangeNoteTemplateCategory
{
    public function __construct(
        private Authorizer $authorizer,
        private NoteTemplateRules $rules,
        private NoteTemplateRepository $templates,
        private TransactionManager $transactions,
        private AuditTrail $audit,
    ) {}

    /**
     * @param  list<mixed>  $phrases
     * @return NoteTemplateData
     *
     * @throws DomainException FORBIDDEN, TEMPLATE_CATEGORY_NOT_FOUND, VERSION_CONFLICT, VALIDATION_FAILED with every broken field, or TEMPLATE_PHRASES_LIMIT
     */
    public function handle(Actor $actor, Uuid $categoryId, int $version, ?string $name, array $phrases): array
    {
        $this->authorizer->check($actor, new Permission(NoteTemplateRules::MANAGE));

        return $this->transactions->transactional(function () use ($actor, $categoryId, $version, $name, $phrases): array {
            $category = $this->templates->get($categoryId);
            [$categoryName, $texts] = $this->rules->validate($categoryId, $name, $phrases);
            $category->change($version, $categoryName, $texts);
            $this->templates->save($category);

            $this->audit->record(new AuditEntry('clinical.template_category_changed', 'clinical.note_template_category', $category->id(), $actor->userId, [
                'name' => $category->name()->value,
                'phrases' => count($category->phrases()),
            ]));

            return NoteTemplateView::of($category);
        });
    }
}
