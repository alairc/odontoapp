<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Anamnesis;

use DateTimeImmutable;
use DateTimeInterface;
use OdontoApp\ClinicalRecords\Domain\Anamnesis\Anamnesis;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;

/**
 * A version of the anamnesis as the API shows it: who filled it and how
 * (RN-PRO-012), the declaration (RN-PRO-015), the alerts (RN-PRO-011), the
 * review (RN-PRO-014) and whether the user asking may review it. Instants are
 * on the clinic's clock, the time zone of `now`.
 *
 * @phpstan-type AnamnesisData array{
 *     id: string,
 *     patient_id: string,
 *     questionnaire_version: int,
 *     source: 'clinic'|'patient',
 *     filled_by: string|null,
 *     filled_by_name: string|null,
 *     filled_at: string,
 *     declared_at: string,
 *     alerts: list<string>,
 *     reviewed: array{by: string, by_name: string|null, at: string}|null,
 *     needs_review: bool,
 *     may_review: bool,
 *     current: bool,
 *     version: int,
 *     answers?: array<string, string|list<string>>,
 * }
 */
final class AnamnesisView
{
    /**
     * @param  array<string, string>  $names  user id => name
     * @return AnamnesisData
     */
    public static function of(Anamnesis $anamnesis, array $names, Actor $actor, DateTimeImmutable $now, bool $current, bool $withAnswers): array
    {
        $local = static fn (DateTimeImmutable $instant): string => $instant->setTimezone($now->getTimezone())->format(DateTimeInterface::ATOM);
        $filledBy = $anamnesis->filledBy();
        $reviewedBy = $anamnesis->reviewedBy();
        $reviewedAt = $anamnesis->reviewedAt();

        $view = [
            'id' => $anamnesis->id()->value,
            'patient_id' => $anamnesis->patientId()->value,
            'questionnaire_version' => $anamnesis->answers()->questionnaire->version,
            'source' => $anamnesis->source()->value,
            'filled_by' => $filledBy?->value,
            'filled_by_name' => $filledBy === null ? null : ($names[$filledBy->value] ?? null),
            'filled_at' => $local($anamnesis->filledAt()),
            'declared_at' => $local($anamnesis->filledAt()),
            'alerts' => $anamnesis->alerts(),
            'reviewed' => $reviewedBy === null || $reviewedAt === null ? null : [
                'by' => $reviewedBy->value,
                'by_name' => $names[$reviewedBy->value] ?? null,
                'at' => $local($reviewedAt),
            ],
            'needs_review' => $anamnesis->needsReview(),
            'may_review' => $anamnesis->needsReview() && $actor->professional,
            'current' => $current,
            'version' => $anamnesis->version(),
        ];

        if ($withAnswers) {
            $view['answers'] = $anamnesis->answers()->values;
        }

        return $view;
    }

    /**
     * @param  list<Anamnesis>  $versions
     * @return list<string>
     */
    public static function userIdsOf(array $versions): array
    {
        $ids = [];

        foreach ($versions as $anamnesis) {
            if ($anamnesis->filledBy() !== null) {
                $ids[$anamnesis->filledBy()->value] = true;
            }

            if ($anamnesis->reviewedBy() !== null) {
                $ids[$anamnesis->reviewedBy()->value] = true;
            }
        }

        return array_map(strval(...), array_keys($ids));
    }
}
