<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

use Illuminate\Support\Facades\DB;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Isolation\CrossTenantCall;
use Tests\Support\Isolation\CrossTenantFixture;
use Tests\Support\Tenancy\InTenant;

/** A record of testing.tenant_records, for the example routes of the probe's self-tests. */
final class ExampleRecordFixture implements CrossTenantFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        $id = Uuid::generate(app(Clock::class))->value;

        InTenant::run($clinicId, fn () => DB::table('testing.tenant_records')->insert([
            'id' => $id,
            'clinic_id' => $clinicId->value,
            'label' => 'ficha fictícia',
        ]));

        return new CrossTenantCall(['record' => $id]);
    }
}
