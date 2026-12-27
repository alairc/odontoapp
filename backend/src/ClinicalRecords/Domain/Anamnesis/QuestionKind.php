<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Domain\Anamnesis;

/**
 * How a question of the anamnesis is answered (PRD-004 §2.1): yes or no (with
 * an optional detail when "yes"), one option, several options, or free text.
 */
enum QuestionKind: string
{
    case YesNo = 'yes_no';
    case Choice = 'choice';
    case Multi = 'multi';
    case Text = 'text';
}
