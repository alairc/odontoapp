<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Application\Waitlist;

use OdontoApp\Patients\Contracts\ClinicPatients;
use OdontoApp\Scheduling\Application\WorkingHours\ProfessionalAgendas;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The fields of a request that other modules answer (RN-AGE-050): an active
 * patient of the clinic (RN-AGE-011) and a professional with an agenda, or
 * none for "any professional". Broken ones go into the violations, thrown
 * together with the others by the request itself.
 */
final readonly class WaitlistForm
{
    public function __construct(
        private ClinicPatients $patients,
        private ProfessionalAgendas $professionals,
    ) {}

    public function patient(?string $patientId, Violations $violations): ?Uuid
    {
        if ($patientId === null || trim($patientId) === '') {
            $violations->add(new Violation('PATIENT_REQUIRED', 'Escolha o paciente.', 'patient_id'));

            return null;
        }

        $id = $violations->collect('patient_id', static fn (): Uuid => new Uuid($patientId));

        if ($id !== null && ! $this->patients->isActivePatient($id)) {
            $violations->add(new Violation('PATIENT_NOT_FOUND', 'Escolha um paciente ativo da clínica.', 'patient_id'));

            return null;
        }

        return $id;
    }

    /** Null is "any professional". */
    public function professional(?string $professionalId, Violations $violations): ?Uuid
    {
        if ($professionalId === null || trim($professionalId) === '') {
            return null;
        }

        $id = $violations->collect('professional_id', static fn (): Uuid => new Uuid($professionalId));

        if ($id !== null && ! $this->professionals->hasAgenda($id)) {
            $violations->add(new Violation('PROFESSIONAL_NOT_FOUND', 'Escolha um profissional da clínica.', 'professional_id'));

            return null;
        }

        return $id;
    }
}
