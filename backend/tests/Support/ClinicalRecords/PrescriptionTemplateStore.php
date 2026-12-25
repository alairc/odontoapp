<?php

declare(strict_types=1);

namespace Tests\Support\ClinicalRecords;

use OdontoApp\ClinicalRecords\Domain\Prescriptions\PrescriptionTemplate;
use OdontoApp\ClinicalRecords\Domain\Prescriptions\PrescriptionTemplateRepository;
use OdontoApp\ClinicalRecords\Domain\Prescriptions\PrescriptionUse;
use OdontoApp\ClinicalRecords\Domain\ValueObject\PrescriptionText;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Tenancy\InTenant;

/** Prescription templates for tests, stored straight through the repository (fictional medicines). */
final class PrescriptionTemplateStore
{
    public static function stored(Uuid $clinicId, string $name = 'Amoxicilina', PrescriptionUse $use = PrescriptionUse::Internal): Uuid
    {
        $id = Uuid::generate(app(Clock::class));

        InTenant::run($clinicId, static function () use ($clinicId, $name, $use, $id): void {
            app(PrescriptionTemplateRepository::class)->save(PrescriptionTemplate::create(
                $id,
                $clinicId,
                PrescriptionText::name($name),
                $use,
                PrescriptionText::optionalLine('500 mg'),
                PrescriptionText::optionalLine('Cápsula'),
                PrescriptionText::optionalText('1 cápsula de 8 em 8 horas por 7 dias'),
                null,
            ));
        });

        return $id;
    }
}
