<?php

declare(strict_types=1);

namespace Tests\Support\ClinicalRecords;

use OdontoApp\ClinicalRecords\Domain\Certificates\Certificate;
use OdontoApp\ClinicalRecords\Domain\Certificates\CertificateRepository;
use OdontoApp\ClinicalRecords\Domain\Certificates\CertificateTerms;
use OdontoApp\ClinicalRecords\Domain\Certificates\IssuedData;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Tenancy\InTenant;

/** Certificates written straight through the repository, for tests that need one in a given state. */
final class CertificateInput
{
    /** A draft of today, by the Professional, without an ICD code. */
    public static function draft(Uuid $clinicId, Uuid $patientId, Uuid $professionalId): Uuid
    {
        $clock = app(Clock::class);
        $id = Uuid::generate($clock);
        $today = $clock->today()->format('Y-m-d');
        $terms = CertificateTerms::fromInput($today, null, null, 0, null, null, null, $today);

        InTenant::run($clinicId, static fn () => app(CertificateRepository::class)->save(
            Certificate::draft($id, $clinicId, $patientId, $professionalId, $terms, false, $professionalId, $clock->now()),
        ));

        return $id;
    }

    /** Issues the certificate by its Professional, with fixed printed data (RN-PRO-049). */
    public static function issue(Uuid $clinicId, Uuid $certificateId): void
    {
        $clock = app(Clock::class);

        InTenant::run($clinicId, static function () use ($clock, $certificateId): void {
            $repository = app(CertificateRepository::class);
            $certificate = $repository->get($certificateId);
            $certificate->issue($certificate->version(), $certificate->professionalId(), self::issuedData($clock->today()->format('Y-m-d')), $clock->now());
            $repository->save($certificate);
        });
    }

    public static function issuedData(string $date): IssuedData
    {
        return new IssuedData('Mariana Lopes', 'Maria Teles', '12345', 'SP', 'Clínica Sorriso Vivo', 'Rua das Flores, 100 - Centro - São Paulo/SP - CEP 01310-100', 'São Paulo', 'SP', '(11) 3456-7890', $date);
    }
}
