<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Templates;

use OdontoApp\ClinicalRecords\Domain\Templates\DefaultNoteTemplates;
use OdontoApp\ClinicalRecords\Domain\Templates\NoteTemplateCategory;
use OdontoApp\ClinicalRecords\Domain\Templates\NoteTemplateRepository;
use OdontoApp\ClinicalRecords\Domain\ValueObject\TemplateText;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Application\Messaging\IntegrationEventConsumer;
use OdontoApp\Shared\Application\Messaging\IntegrationMessage;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * On clinics.clinic_registered.v1, gives the new clinic the default evolution
 * templates (RN-PRO-003, D-080). The InboxGuard runs it once per event, in the
 * event's clinic; a clinic that already has templates is left as it is.
 */
#[NoPermissionRequired(reason: 'Runs for the system when a clinic is registered, not on behalf of a user (D-080).')]
final readonly class SeedDefaultNoteTemplates implements IntegrationEventConsumer
{
    public function __construct(
        private NoteTemplateRepository $templates,
        private Clock $clock,
    ) {}

    public function handle(IntegrationMessage $message): void
    {
        if ($this->templates->all() !== []) {
            return;
        }

        foreach (DefaultNoteTemplates::all() as $name => $phrases) {
            $this->templates->save(NoteTemplateCategory::create(
                Uuid::generate($this->clock),
                $message->clinicId,
                TemplateText::categoryName($name),
                array_map(static fn (string $phrase): TemplateText => TemplateText::phrase($phrase), $phrases),
            ));
        }
    }
}
