<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Exams;

use OdontoApp\ClinicalRecords\Contracts\Permissions;
use OdontoApp\ClinicalRecords\Domain\Exams\ExamStorageQuotas;
use OdontoApp\ClinicalRecords\Domain\Exams\ExamStorageUsage;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Domain\Error\DomainException;

/**
 * How much of the clinic's exam storage is used, removed files included
 * (RN-PRO-034, RN-ASS-009), for the bar of the Exames tab, with clinical.view.
 */
#[RequiresPermission(Permissions::CLINICAL_VIEW)]
final readonly class ShowExamStorage
{
    public function __construct(
        private Authorizer $authorizer,
        private ExamStorageUsage $usage,
        private ExamStorageQuotas $quotas,
    ) {}

    /**
     * @return array{used_bytes: int, limit_bytes: int|null, limit: string|null}
     *
     * @throws DomainException FORBIDDEN
     */
    public function handle(Actor $actor): array
    {
        $this->authorizer->check($actor, new Permission(Permissions::CLINICAL_VIEW));

        $quota = $this->quotas->current();

        return ['used_bytes' => $this->usage->usedBytes(), 'limit_bytes' => $quota->limitBytes, 'limit' => $quota->describe()];
    }
}
