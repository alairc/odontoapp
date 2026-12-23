<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

use OdontoApp\Shared\Domain\Time\Clock;

/** PUT clinical-notes/{note}: a correction by the author, with the reason. */
final class CorrectClinicalNoteFixture extends ClinicalNoteFixture
{
    protected function payload(): array
    {
        return ['version' => 1, 'date' => app(Clock::class)->today()->format('Y-m-d'), 'text' => 'Texto corrigido.', 'reason' => 'Erro de digitação.'];
    }
}
