<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Domain\Anamnesis;

/**
 * The answers of one filled anamnesis, already checked against the version of
 * the questionnaire they answer (RN-PRO-010). Built only by
 * Questionnaire::answers(). Blank answers are not kept.
 */
final readonly class AnamnesisAnswers
{
    /**
     * @param  array<string, string|list<string>>  $values  question key (or "<key>_detail") => answer
     */
    public function __construct(
        public Questionnaire $questionnaire,
        public array $values,
    ) {}

    /**
     * The risk answers (RN-PRO-011), in the questionnaire's order: "Alergia:
     * penicilina", "Diabetes", "Gravidez", "Bisfosfonato: Zometa"…
     *
     * @return list<string>
     */
    public function alerts(): array
    {
        $alerts = [];

        foreach ($this->questionnaire->questions as $question) {
            $value = $this->values[$question->key] ?? null;

            if ($question->kind === QuestionKind::YesNo && $question->alert !== null && $value === 'yes') {
                $detail = $this->values[$question->detailKey()] ?? null;
                $alerts[] = is_string($detail) ? $question->alert.': '.$detail : $question->alert;
            }

            if ($question->kind === QuestionKind::Multi && is_array($value)) {
                foreach ($value as $code) {
                    $option = $question->option($code);

                    if ($option !== null && $option->alert) {
                        $alerts[] = ($question->alert ?? '').$option->label;
                    }
                }
            }
        }

        return $alerts;
    }
}
