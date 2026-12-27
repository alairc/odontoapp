<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Domain\Anamnesis;

/** One option of a choice or multi question; `alert` marks a risk answer (RN-PRO-011). */
final readonly class QuestionOption
{
    public function __construct(
        public string $code,
        public string $label,
        public bool $alert = false,
    ) {}
}
