<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

/** POST patients/{patient}/anamnesis-links: a link without e-mail (RN-PRO-016). */
final class IssueAnamnesisLinkFixture extends ClinicPatientFixture
{
    protected function payload(): array
    {
        return ['send_email' => false];
    }
}
