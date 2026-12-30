<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Contracts;

/** The exam storage of the current clinic, for the use of the plan (RN-ASS-009, RN-ASS-012). */
interface ExamStorage
{
    /** Every file kept, the removed ones included. */
    public function usedBytes(): int;

    /** Null is unlimited. */
    public function limitBytes(): ?int;
}
