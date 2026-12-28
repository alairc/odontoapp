<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Isolation\CrossTenantCall;
use Tests\Support\Isolation\CrossTenantFixture;
use Tests\Support\Receivables\StoredAccount;
use Tests\Support\Scheduling\AppointmentInput;

/** patients/{patient}/receivables: a patient of the clinic with an approved plan (RN-FIN-022). */
final class PatientReceivablesFixture implements CrossTenantFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        $patient = AppointmentInput::patient($clinicId);
        StoredAccount::open($clinicId, $titular, $patient);

        return new CrossTenantCall(['patient' => $patient->value]);
    }
}
