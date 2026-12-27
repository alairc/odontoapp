<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\ClinicalRecords\ExamFileInput;

/** GET exam-files/{file}/content: with a valid link (the probe sends it in the body, read like the query). */
final class ExamFileContentFixture extends ExamFileFixture
{
    protected function payload(Uuid $file): array
    {
        return ExamFileInput::link($file);
    }
}
