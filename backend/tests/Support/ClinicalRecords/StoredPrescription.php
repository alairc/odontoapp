<?php

declare(strict_types=1);

namespace Tests\Support\ClinicalRecords;

use OdontoApp\ClinicalRecords\Domain\Prescriptions\Prescription;
use OdontoApp\ClinicalRecords\Domain\Prescriptions\PrescriptionItem;
use OdontoApp\ClinicalRecords\Domain\Prescriptions\PrescriptionRepository;
use OdontoApp\ClinicalRecords\Domain\Prescriptions\PrescriptionUse;
use OdontoApp\ClinicalRecords\Domain\ValueObject\PrescriptionText;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Tenancy\InTenant;

/** Prescriptions written straight through the repository, for tests that need one in a given state. */
final class StoredPrescription
{
    /** The body of one item of internal use, as the API takes it. */
    public const array ITEM = ['medication' => 'Dipirona 500 mg', 'concentration' => '500 mg', 'presentation' => 'Comprimido', 'posology' => 'Tomar 1 comprimido a cada 6 horas, se dor.', 'use' => 'internal'];

    /** A draft by the Professional, with one item of internal use. */
    public static function draft(Uuid $clinicId, Uuid $patientId, Uuid $professionalId): Uuid
    {
        $clock = app(Clock::class);
        $id = Uuid::generate($clock);
        $item = new PrescriptionItem(
            PrescriptionText::medication(self::ITEM['medication']),
            PrescriptionText::optionalLine(self::ITEM['concentration']),
            PrescriptionText::optionalLine(self::ITEM['presentation']),
            PrescriptionText::optionalText(self::ITEM['posology']),
            PrescriptionUse::Internal,
        );

        InTenant::run($clinicId, static fn () => app(PrescriptionRepository::class)->save(
            Prescription::draft($id, $clinicId, $patientId, $professionalId, [$item], null, $professionalId, $clock->now()),
        ));

        return $id;
    }

    /** Issues the prescription by its Professional, with fixed printed data (RN-PRO-049). */
    public static function issue(Uuid $clinicId, Uuid $prescriptionId): void
    {
        $clock = app(Clock::class);

        InTenant::run($clinicId, static function () use ($clock, $prescriptionId): void {
            $repository = app(PrescriptionRepository::class);
            $prescription = $repository->get($prescriptionId);
            $prescription->issue($prescription->version(), $prescription->professionalId(), CertificateInput::issuedData($clock->today()->format('Y-m-d')), $clock->now());
            $repository->save($prescription);
        });
    }
}
