<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Exams;

use OdontoApp\ClinicalRecords\Domain\Exams\DefaultExamGroups;
use OdontoApp\ClinicalRecords\Domain\Exams\ExamGroup;
use OdontoApp\ClinicalRecords\Domain\Exams\ExamGroupRepository;
use OdontoApp\ClinicalRecords\Domain\ValueObject\CatalogName;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Application\Messaging\IntegrationEventConsumer;
use OdontoApp\Shared\Application\Messaging\IntegrationMessage;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * On clinics.clinic_registered.v1, gives the new clinic the default exam
 * groups, without exams (D-082, RN-IAM-004). The InboxGuard runs it once per
 * event, in the event's clinic; a clinic that already has groups is left as it is.
 */
#[NoPermissionRequired(reason: 'Runs for the system when a clinic is registered, not on behalf of a user (D-082).')]
final readonly class SeedDefaultExamGroups implements IntegrationEventConsumer
{
    public function __construct(
        private ExamGroupRepository $groups,
        private Clock $clock,
    ) {}

    public function handle(IntegrationMessage $message): void
    {
        if ($this->groups->all() !== []) {
            return;
        }

        foreach (DefaultExamGroups::names() as $name) {
            $this->groups->save(ExamGroup::create(Uuid::generate($this->clock), $message->clinicId, CatalogName::group($name)));
        }
    }
}
