<?php

declare(strict_types=1);

namespace Tests\Support\Authorization\Fixtures;

use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Isolation\CrossTenantCall;
use Tests\Support\Isolation\CrossTenantFixture;

/** The export of a report as CSV, which needs no renderer; the reports without a required period take it or ignore it (RN-REL-010). */
final class ReportExportFixture implements CrossTenantFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        return new CrossTenantCall(['from' => '2026-12-01', 'to' => '2026-12-31', 'format' => 'csv']);
    }
}
