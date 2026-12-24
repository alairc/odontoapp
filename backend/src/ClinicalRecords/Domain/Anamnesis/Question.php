<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Domain\Anamnesis;

/**
 * One question of the anamnesis questionnaire (RN-PRO-010).
 *
 * A yes-or-no question may ask for a detail when the answer is "yes" ("Qual?");
 * the detail is answered under "<key>_detail". A risk question (RN-PRO-011)
 * names the alert it raises: a yes-or-no question raises `alert` (followed by
 * the detail, when there is one) on "yes"; a multi question raises
 * `alert` + the option label for each option marked as an alert.
 */
final readonly class Question
{
    public const int DETAIL_MAX = 200;

    public const int TEXT_MAX = 500;

    /**
     * @param  list<QuestionOption>  $options
     */
    public function __construct(
        public string $key,
        public string $section,
        public string $group,
        public QuestionKind $kind,
        public string $label,
        public array $options = [],
        public ?string $detailLabel = null,
        public ?string $alert = null,
    ) {}

    public function detailKey(): string
    {
        return $this->key.'_detail';
    }

    public function option(string $code): ?QuestionOption
    {
        foreach ($this->options as $option) {
            if ($option->code === $code) {
                return $option;
            }
        }

        return null;
    }

    /** Whether this question can raise an alert at all. */
    public function raisesAlerts(): bool
    {
        if ($this->kind === QuestionKind::YesNo) {
            return $this->alert !== null;
        }

        foreach ($this->options as $option) {
            if ($option->alert) {
                return true;
            }
        }

        return false;
    }
}
