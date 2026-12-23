<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

/** POST clinical-notes/{note}/addenda: an addendum under the evolution. */
final class ClinicalNoteAddendumFixture extends ClinicalNoteFixture
{
    protected function payload(): array
    {
        return ['text' => 'Paciente ligou: sem dor após o procedimento.'];
    }
}
