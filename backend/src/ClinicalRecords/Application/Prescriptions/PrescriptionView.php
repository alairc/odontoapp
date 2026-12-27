<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Prescriptions;

use DateTimeImmutable;
use DateTimeInterface;
use OdontoApp\ClinicalRecords\Domain\Prescriptions\Prescription;
use OdontoApp\ClinicalRecords\Domain\Prescriptions\PrescriptionItem;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;

/**
 * A prescription as the API shows it (RN-PRO-042, RN-PRO-046): its items in
 * the order typed, the guidance, the state (draft, issued or annulled), what
 * was kept when issued (RN-PRO-049) and what the user may do with it.
 *
 * @phpstan-type PrescriptionItemData array{medication: string, concentration: string|null, presentation: string|null, posology: string|null, use: string}
 * @phpstan-type PrescriptionData array{
 *     id: string,
 *     patient_id: string,
 *     status: 'draft'|'issued'|'annulled',
 *     professional_id: string,
 *     professional_name: string|null,
 *     items: list<PrescriptionItemData>,
 *     guidance: string|null,
 *     created_by: string,
 *     created_by_name: string|null,
 *     created_at: string,
 *     updated_at: string,
 *     issued: array<string, string|null>|null,
 *     annulled: array{by: string, by_name: string|null, at: string, reason: string}|null,
 *     may_edit: bool,
 *     may_issue: bool,
 *     may_annul: bool,
 *     version: int
 * }
 */
final class PrescriptionView
{
    /**
     * @param  array<string, string>  $names  user id => name
     * @return PrescriptionData
     */
    public static function of(Prescription $prescription, array $names, Actor $actor, DateTimeImmutable $now): array
    {
        $local = static fn (DateTimeImmutable $instant): string => $instant->setTimezone($now->getTimezone())->format(DateTimeInterface::ATOM);
        $issuedAt = $prescription->issuedAt();
        $issued = $prescription->issued();
        $annulledBy = $prescription->annulledBy();
        $annulledAt = $prescription->annulledAt();
        $annulReason = $prescription->annulReason();
        $mine = $actor->userId->equals($prescription->professionalId());
        $issuedOpen = $prescription->isIssued() && ! $prescription->isAnnulled();

        return [
            'id' => $prescription->id()->value,
            'patient_id' => $prescription->patientId()->value,
            'status' => $prescription->isAnnulled() ? 'annulled' : ($prescription->isIssued() ? 'issued' : 'draft'),
            'professional_id' => $prescription->professionalId()->value,
            'professional_name' => $issued->professionalName ?? $names[$prescription->professionalId()->value] ?? null,
            'items' => array_map(static fn (PrescriptionItem $item): array => $item->toArray(), $prescription->items()),
            'guidance' => $prescription->guidance()?->value,
            'created_by' => $prescription->createdBy()->value,
            'created_by_name' => $names[$prescription->createdBy()->value] ?? null,
            'created_at' => $local($prescription->createdAt()),
            'updated_at' => $local($prescription->updatedAt()),
            'issued' => $issuedAt === null ? null : ['at' => $local($issuedAt), ...($issued?->toArray() ?? [])],
            'annulled' => $annulledBy === null || $annulledAt === null || $annulReason === null ? null : [
                'by' => $annulledBy->value,
                'by_name' => $names[$annulledBy->value] ?? null,
                'at' => $local($annulledAt),
                'reason' => $annulReason->value,
            ],
            'may_edit' => $prescription->isDraft(),
            'may_issue' => $prescription->isDraft() && $mine,
            'may_annul' => $issuedOpen && ($mine || $actor->titular),
            'version' => $prescription->version(),
        ];
    }

    /**
     * Every user a list of prescriptions names.
     *
     * @param  list<Prescription>  $prescriptions
     * @return list<string>
     */
    public static function userIdsOf(array $prescriptions): array
    {
        $ids = [];

        foreach ($prescriptions as $prescription) {
            $ids[] = $prescription->professionalId()->value;
            $ids[] = $prescription->createdBy()->value;
            $ids[] = $prescription->annulledBy()?->value;
        }

        return array_values(array_unique(array_filter($ids, is_string(...))));
    }
}
