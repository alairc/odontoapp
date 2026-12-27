<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Domain\Anamnesis;

use Normalizer;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;

/**
 * The anamnesis questionnaire, versioned (RN-PRO-010): the questions of the
 * legacy (PRD-004 §2.1), with the risk answers that raise alerts (RN-PRO-011).
 * Each filled anamnesis keeps the version it answered, so the questions can
 * change without losing old answers: a new version is a new method here, and
 * the old ones stay.
 *
 * Every question is optional. A yes-or-no answer is "yes" or "no"; a choice,
 * one option code; a multi, a list of option codes; a text or a detail, up to
 * 500 or 200 characters.
 */
final readonly class Questionnaire
{
    public const int CURRENT = 1;

    /** @var array<string, string> section code => title */
    public const array SECTIONS = [
        'general' => 'Estado de saúde geral',
        'oral' => 'Estado de saúde bucal',
    ];

    /**
     * @param  list<Question>  $questions
     */
    private function __construct(
        public int $version,
        public array $questions,
    ) {}

    public static function current(): self
    {
        return self::version(self::CURRENT);
    }

    /**
     * @throws DomainException ANAMNESIS_QUESTIONNAIRE_NOT_FOUND (404)
     */
    public static function version(int $version): self
    {
        return match ($version) {
            1 => self::v1(),
            default => throw DomainException::notFound('ANAMNESIS_QUESTIONNAIRE_NOT_FOUND', 'Questionário de anamnese não encontrado.'),
        };
    }

    public function question(string $key): ?Question
    {
        foreach ($this->questions as $question) {
            if ($question->key === $key) {
                return $question;
            }
        }

        return null;
    }

    /**
     * Checks and normalizes the answers: unknown keys, values out of the
     * options and texts too long are all reported at once, each under its key.
     * Blank answers are left out; a detail is kept only with "yes".
     *
     * @param  array<mixed>  $input
     *
     * @throws DomainException VALIDATION_FAILED with ANAMNESIS_ANSWER_UNKNOWN, ANAMNESIS_ANSWER_INVALID or ANAMNESIS_ANSWER_TOO_LONG
     */
    public function answers(array $input): AnamnesisAnswers
    {
        $violations = [];
        $details = [];

        foreach ($this->questions as $question) {
            if ($question->kind === QuestionKind::YesNo && $question->detailLabel !== null) {
                $details[$question->detailKey()] = $question;
            }
        }

        foreach (array_keys($input) as $key) {
            if (! is_string($key) || ($this->question($key) === null && ! isset($details[$key]))) {
                $violations[] = new Violation('ANAMNESIS_ANSWER_UNKNOWN', 'Esta pergunta não existe no questionário.', (string) $key);
            }
        }

        $answers = [];

        foreach ($this->questions as $question) {
            $value = $input[$question->key] ?? null;

            if ($value === null || $value === '' || $value === []) {
                continue;
            }

            $answer = self::answerOf($question, $value);

            if ($answer instanceof Violation) {
                $violations[] = $answer;

                continue;
            }

            $answers[$question->key] = $answer;
        }

        foreach ($details as $key => $question) {
            $value = $input[$key] ?? null;

            if ($value === null || $value === '') {
                continue;
            }

            $text = is_string($value) ? self::clean($value) : null;

            if ($text === null) {
                $violations[] = self::invalid($key);
            } elseif (mb_strlen($text) > Question::DETAIL_MAX) {
                $violations[] = new Violation('ANAMNESIS_ANSWER_TOO_LONG', 'A resposta pode ter no máximo 200 caracteres.', $key);
            } elseif ($text !== '' && ($answers[$question->key] ?? null) === 'yes') {
                $answers[$key] = $text;
            }
        }

        if ($violations !== []) {
            throw DomainException::businessRule('VALIDATION_FAILED', 'Há respostas inválidas. Corrija as perguntas indicadas.', ...$violations);
        }

        return new AnamnesisAnswers($this, $answers);
    }

    /**
     * @return string|list<string>|Violation
     */
    private static function answerOf(Question $question, mixed $value): string|array|Violation
    {
        return match ($question->kind) {
            QuestionKind::YesNo => $value === 'yes' || $value === 'no' ? $value : self::invalid($question->key),
            QuestionKind::Choice => is_string($value) && $question->option($value) !== null ? $value : self::invalid($question->key),
            QuestionKind::Multi => self::multiOf($question, $value),
            QuestionKind::Text => self::textOf($question, $value),
        };
    }

    /**
     * @return list<string>|Violation the codes in the questionnaire's order, without repeats
     */
    private static function multiOf(Question $question, mixed $value): array|Violation
    {
        if (! is_array($value) || ! array_is_list($value)) {
            return self::invalid($question->key);
        }

        foreach ($value as $code) {
            if (! is_string($code) || $question->option($code) === null) {
                return self::invalid($question->key);
            }
        }

        $codes = [];

        foreach ($question->options as $option) {
            if (in_array($option->code, $value, true)) {
                $codes[] = $option->code;
            }
        }

        return $codes;
    }

    private static function textOf(Question $question, mixed $value): string|Violation
    {
        if (! is_string($value)) {
            return self::invalid($question->key);
        }

        $text = self::clean($value);

        if (mb_strlen($text) > Question::TEXT_MAX) {
            return new Violation('ANAMNESIS_ANSWER_TOO_LONG', 'A resposta pode ter no máximo 500 caracteres.', $question->key);
        }

        return $text;
    }

    private static function invalid(string $key): Violation
    {
        return new Violation('ANAMNESIS_ANSWER_INVALID', 'Resposta fora das opções desta pergunta.', $key);
    }

    private static function clean(string $value): string
    {
        $normalized = Normalizer::normalize($value, Normalizer::FORM_C);

        return trim((string) preg_replace('/\s+/u', ' ', $normalized === false ? '' : $normalized));
    }

    /** The questionnaire of the legacy (PRD-004 §2.1). */
    private static function v1(): self
    {
        $yesNo = static fn (string $key, string $section, string $group, string $label, ?string $detail = null, ?string $alert = null): Question => new Question($key, $section, $group, QuestionKind::YesNo, $label, [], $detail, $alert);
        $options = static fn (array $labels, array $alerts = []): array => array_map(
            static fn (string $code, string $label): QuestionOption => new QuestionOption($code, $label, in_array($code, $alerts, true)),
            array_keys($labels),
            array_values($labels),
        );

        return new self(1, [
            $yesNo('medical_treatment', 'general', 'treatment', 'Está em tratamento médico atualmente?', 'Qual?'),
            $yesNo('medication', 'general', 'treatment', 'Está tomando algum medicamento?', 'Qual?'),
            $yesNo('allergy', 'general', 'treatment', 'Tem alergia a algum produto?', 'A quê?', 'Alergia'),
            new Question('diseases', 'general', 'diseases', QuestionKind::Multi, 'Doenças (marque as que tem ou teve)', $options([
                'heart_problems' => 'Problemas cardíacos',
                'diabetes' => 'Diabetes',
                'hypoglycemia' => 'Hipoglicemia',
                'cancer' => 'Câncer',
                'rheumatic_fever' => 'Febre reumática',
                'prolonged_bleeding' => 'Sangramento abundante ou prolongado',
                'hepatitis' => 'Hepatite A, B ou C',
                'tuberculosis' => 'Tuberculose',
                'emphysema' => 'Enfisema',
                'asthma' => 'Asma ou bronquite',
                'hemophilia' => 'Hemofilia',
                'syphilis' => 'Sífilis',
                'hiv' => 'HIV',
                'gastritis' => 'Gastrite',
                'ulcer' => 'Úlcera',
                'epilepsy' => 'Epilepsia',
                'fainting' => 'Desmaios',
                'seizures' => 'Convulsões',
            ], ['heart_problems', 'diabetes', 'prolonged_bleeding', 'hemophilia']), null, ''),
            new Question('general_conditions', 'general', 'diseases', QuestionKind::Text, 'Condições gerais'),
            new Question('blood_pressure', 'general', 'pressure', QuestionKind::Choice, 'Pressão arterial', $options([
                'normal' => 'Normal',
                'high' => 'Alta',
                'low' => 'Baixa',
            ])),
            $yesNo('pregnant', 'general', 'pressure', 'Está grávida ou suspeita estar?', null, 'Gravidez'),
            new Question('bone_conditions', 'general', 'bones', QuestionKind::Multi, 'Condições ósseas', $options([
                'bone_cancer' => 'Câncer nos ossos',
                'bone_metastases' => 'Metástases ósseas',
                'multiple_myeloma' => 'Mieloma múltiplo',
                'malignant_hypercalcemia' => 'Hipercalcemia maligna',
                'osteogenesis_imperfecta' => 'Osteogênese imperfeita',
                'osteopenia_supplementation' => 'Osteopenia com suplementação',
                'osteoporosis' => 'Osteoporose',
                'paget_disease' => 'Doença de Paget',
                'rheumatoid_arthritis' => 'Artrite reumatoide',
            ])),
            new Question('bisphosphonates', 'general', 'bones', QuestionKind::Multi, 'Já usou algum destes medicamentos (bisfosfonatos)?', $options([
                'actonel' => 'Actonel',
                'alendil' => 'Alendil',
                'aredia' => 'Aredia',
                'zometa' => 'Zometa',
            ], ['actonel', 'alendil', 'aredia', 'zometa']), null, 'Bisfosfonato: '),
            $yesNo('smoker', 'oral', 'oral', 'É fumante?'),
            $yesNo('bruxism', 'oral', 'oral', 'Range ou aperta os dentes?'),
            $yesNo('head_pain', 'oral', 'oral', 'Tem dores na cabeça, pescoço ou face?'),
            $yesNo('gum_bleeding', 'oral', 'oral', 'Tem sangramento na gengiva?'),
            $yesNo('anesthetic_reaction', 'oral', 'oral', 'Já teve reação a anestésico odontológico?', 'Qual?', 'Reação a anestésico'),
            new Question('last_dental_visit', 'oral', 'oral', QuestionKind::Text, 'Última visita ao dentista'),
        ]);
    }
}
