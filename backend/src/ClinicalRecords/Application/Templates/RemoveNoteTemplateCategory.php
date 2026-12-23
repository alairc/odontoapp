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
 * Removes a category with its phrases, with catalog.manage (RN-PRO-003). The
 * evolutions that used its phrases keep their text.
 */
#[RequiresPermission(NoteTemplateRules::MANAGE)]
final readonly class RemoveNoteTemplateCategory
{
    public function __construct(
        private Authorizer $authorizer,
        private NoteTemplateRepository $templates,
        private TransactionManager $transactions,
        private AuditTrail $audit,
    ) {}

    /**
     * @throws DomainException FORBIDDEN, TEMPLATE_CATEGORY_NOT_FOUND or VERSION_CONFLICT
     */
    public function handle(Actor $actor, Uuid $categoryId, int $version): void
    {
        $this->authorizer->check($actor, new Permission(NoteTemplateRules::MANAGE));

        $this->transactions->transactional(function () use ($actor, $categoryId, $version): void {
            $category = $this->templates->get($categoryId);
            $category->assertVersion($version);
            $this->templates->remove($category);

            $this->audit->record(new AuditEntry('clinical.template_category_removed', 'clinical.note_template_category', $category->id(), $actor->userId, [
                'name' => $category->name()->value,
            ]));
        });
    }
}
