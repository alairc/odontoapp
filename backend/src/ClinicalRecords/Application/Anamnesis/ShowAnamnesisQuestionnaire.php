<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Anamnesis;

use OdontoApp\ClinicalRecords\Domain\Anamnesis\Question;
use OdontoApp\ClinicalRecords\Domain\Anamnesis\QuestionKind;
use OdontoApp\ClinicalRecords\Domain\Anamnesis\Questionnaire;
use OdontoApp\ClinicalRecords\Domain\Anamnesis\QuestionOption;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Domain\Error\DomainException;

/**
 * A version of the anamnesis questionnaire (RN-PRO-010), so the screens draw
 * the questions and show old answers with the questions they answered.
 *
 * @phpstan-type QuestionnaireData array{
 *     version: int,
 *     sections: list<array{key: string, title: string, questions: list<array{
 *         key: string,
 *         group: string,
 *         kind: string,
 *         label: string,
 *         options: list<array{code: string, label: string, alert: bool}>,
 *         detail_key: string|null,
 *         detail_label: string|null,
 *         alert: bool,
 *     }>}>,
 * }
 */
#[NoPermissionRequired(reason: 'The questions are the same for every clinic and carry no patient data; the patient link shows them without login.')]
final readonly class ShowAnamnesisQuestionnaire
{
    /**
     * @return QuestionnaireData
     *
     * @throws DomainException ANAMNESIS_QUESTIONNAIRE_NOT_FOUND (404)
     */
    public function handle(?int $version = null): array
    {
        return self::of(Questionnaire::version($version ?? Questionnaire::CURRENT));
    }

    /**
     * @return QuestionnaireData
     */
    public static function of(Questionnaire $questionnaire): array
    {
        $sections = [];

        foreach (Questionnaire::SECTIONS as $key => $title) {
            $questions = array_values(array_filter($questionnaire->questions, static fn (Question $question): bool => $question->section === $key));

            $sections[] = [
                'key' => $key,
                'title' => $title,
                'questions' => array_map(static fn (Question $question): array => [
                    'key' => $question->key,
                    'group' => $question->group,
                    'kind' => $question->kind->value,
                    'label' => $question->label,
                    'options' => array_map(static fn (QuestionOption $option): array => [
                        'code' => $option->code,
                        'label' => $option->label,
                        'alert' => $option->alert,
                    ], $question->options),
                    'detail_key' => $question->kind === QuestionKind::YesNo && $question->detailLabel !== null ? $question->detailKey() : null,
                    'detail_label' => $question->detailLabel,
                    'alert' => $question->raisesAlerts(),
                ], $questions),
            ];
        }

        return ['version' => $questionnaire->version, 'sections' => $sections];
    }
}
