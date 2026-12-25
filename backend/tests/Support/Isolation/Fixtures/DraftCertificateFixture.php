<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Isolation\CrossTenantCall;

/** POST patients/{patient}/certificates: a draft of today for the titular, a Professional (RN-PRO-046). */
final class DraftCertificateFixture extends ClinicPatientFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        $call = parent::create($clinicId, $titular);

        return new CrossTenantCall($call->parameters, [
            'professional_id' => $titular->value,
            'date' => app(Clock::class)->today()->format('Y-m-d'),
        ]);
    }

    protected function payload(): array
    {
        return [];
    }
}
