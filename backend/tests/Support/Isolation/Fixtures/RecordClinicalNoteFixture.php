<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Authorization\CallerFixture;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantCall;

/** POST patients/{patient}/clinical-notes: an evolution of today, by a Professional (D-073). */
final class RecordClinicalNoteFixture extends ClinicPatientFixture implements CallerFixture
{
    public function caller(Uuid $clinicId, Uuid $titular): Uuid
    {
        return IdentityInput::professionalOf($clinicId, $titular, 'dentista.'.bin2hex(random_bytes(4)).'@clinica.example');
    }

    public function createFor(Uuid $clinicId, Uuid $titular, Uuid $caller): CrossTenantCall
    {
        return $this->create($clinicId, $titular);
    }

    protected function payload(): array
    {
        return ['date' => app(Clock::class)->today()->format('Y-m-d'), 'text' => 'Consulta de avaliação, sem queixas.'];
    }
}
