<?php

declare(strict_types=1);

namespace Tests\Support\ClinicalRecords;

use OdontoApp\ClinicalRecords\Domain\Templates\NoteTemplateCategory;
use OdontoApp\ClinicalRecords\Domain\Templates\NoteTemplateRepository;
use OdontoApp\ClinicalRecords\Domain\ValueObject\TemplateText;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Tenancy\InTenant;

/** Evolution template categories stored straight through the repository, for fixtures. */
final class TemplateInput
{
    /**
     * @param  list<string>  $phrases
     */
    public static function stored(Uuid $clinicId, string $name = 'Endodontia', array $phrases = ['Abertura coronária.']): Uuid
    {
        $id = Uuid::generate(app(Clock::class));

        InTenant::run($clinicId, static function () use ($clinicId, $name, $phrases, $id): void {
            app(NoteTemplateRepository::class)->save(NoteTemplateCategory::create(
                $id,
                $clinicId,
                TemplateText::categoryName($name),
                array_map(static fn (string $phrase): TemplateText => TemplateText::phrase($phrase), $phrases),
            ));
        });

        return $id;
    }
}
