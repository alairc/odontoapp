<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Authorization\CallerFixture;
use Tests\Support\ClinicalRecords\NoteInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantCall;
use Tests\Support\Isolation\CrossTenantFixture;
use Tests\Support\Scheduling\AppointmentInput;

/**
 * clinical-notes/{note}: an evolution of today, for a patient of the clinic,
 * by the titular (isolation) or by the Professional who calls (permissions:
 * only the author corrects or annuls, RN-PRO-004, RN-PRO-005); the body is the
 * one each route accepts (a new note is at version 1).
 */
abstract class ClinicalNoteFixture implements CallerFixture, CrossTenantFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        return $this->createFor($clinicId, $titular, $titular);
    }

    public function caller(Uuid $clinicId, Uuid $titular): Uuid
    {
        return IdentityInput::professionalOf($clinicId, $titular, 'dentista.'.bin2hex(random_bytes(4)).'@clinica.example');
    }

    public function createFor(Uuid $clinicId, Uuid $titular, Uuid $caller): CrossTenantCall
    {
        $id = NoteInput::stored($clinicId, AppointmentInput::patient($clinicId), $caller);

        return new CrossTenantCall(['note' => $id->value], $this->payload());
    }

    /**
     * @return array<string, mixed>
     */
    abstract protected function payload(): array;
}
