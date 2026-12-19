<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

use OdontoApp\Patients\Domain\Patient;
use OdontoApp\Patients\Domain\PatientRepository;
use OdontoApp\Patients\Domain\ValueObject\PatientData;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Isolation\CrossTenantCall;
use Tests\Support\Isolation\CrossTenantFixture;
use Tests\Support\Tenancy\InTenant;

/**
 * A patient of the clinic, for the routes patients/{patient}; the body is the
 * one each route accepts (a new patient is at version 1).
 */
abstract class ClinicPatientFixture implements CrossTenantFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        $clock = app(Clock::class);
        $id = Uuid::generate($clock);

        InTenant::run($clinicId, static function () use ($clock, $clinicId, $id): void {
            $data = PatientData::fromInput(['name' => 'Beatriz Nunes Rocha'], $clock->today());
            app(PatientRepository::class)->add(Patient::register($id, $clinicId, $data, Uuid::generate($clock), $clock->now()));
        });

        return new CrossTenantCall(['patient' => $id->value], $this->payload());
    }

    /**
     * @return array<string, mixed>
     */
    abstract protected function payload(): array;
}
