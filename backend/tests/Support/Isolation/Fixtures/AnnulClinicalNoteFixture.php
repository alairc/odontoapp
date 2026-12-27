<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

/** POST clinical-notes/{note}/annul: an annulment with the reason. */
final class AnnulClinicalNoteFixture extends ClinicalNoteFixture
{
    protected function payload(): array
    {
        return ['version' => 1, 'reason' => 'Registrada no paciente errado.'];
    }
}
