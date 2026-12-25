<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Certificates;

use DateTimeImmutable;
use DateTimeInterface;
use OdontoApp\ClinicalRecords\Domain\Certificates\Certificate;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;

/**
 * A certificate as the API shows it (RN-PRO-043, RN-PRO-046): its terms, the
 * text it prints, the state (draft, issued or annulled), what was kept when
 * issued (RN-PRO-049) and what the user may do with it.
 *
 * @phpstan-type CertificateData array{
 *     id: string,
 *     patient_id: string,
 *     status: 'draft'|'issued'|'annulled',
 *     professional_id: string,
 *     professional_name: string|null,
 *     date: string,
 *     start_time: string|null,
 *     end_time: string|null,
 *     leave_days: int,
 *     purpose: string,
 *     other_purpose: string|null,
 *     cid: string|null,
 *     cid_consent: array{by: string, by_name: string|null, at: string}|null,
 *     text: string,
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
final class CertificateView
{
    /**
     * @param  array<string, string>  $names  user id => name
     * @return CertificateData
     */
    public static function of(Certificate $certificate, string $patientName, array $names, Actor $actor, DateTimeImmutable $now): array
    {
        $local = static fn (DateTimeImmutable $instant): string => $instant->setTimezone($now->getTimezone())->format(DateTimeInterface::ATOM);
        $terms = $certificate->terms();
        $consent = $certificate->cidConsent();
        $issuedAt = $certificate->issuedAt();
        $issued = $certificate->issued();
        $annulledBy = $certificate->annulledBy();
        $annulledAt = $certificate->annulledAt();
        $annulReason = $certificate->annulReason();
        $mine = $actor->userId->equals($certificate->professionalId());
        $issuedOpen = $certificate->isIssued() && ! $certificate->isAnnulled();

        return [
            'id' => $certificate->id()->value,
            'patient_id' => $certificate->patientId()->value,
            'status' => $certificate->isAnnulled() ? 'annulled' : ($certificate->isIssued() ? 'issued' : 'draft'),
            'professional_id' => $certificate->professionalId()->value,
            'professional_name' => $issued->professionalName ?? $names[$certificate->professionalId()->value] ?? null,
            'date' => $terms->attendedOn,
            'start_time' => $terms->startTime,
            'end_time' => $terms->endTime,
            'leave_days' => $terms->leaveDays,
            'purpose' => $terms->purpose->value,
            'other_purpose' => $terms->otherPurpose,
            'cid' => $terms->cid,
            'cid_consent' => $consent === null ? null : ['by' => $consent->by->value, 'by_name' => $names[$consent->by->value] ?? null, 'at' => $local($consent->at)],
            'text' => $certificate->text($patientName),
            'created_by' => $certificate->createdBy()->value,
            'created_by_name' => $names[$certificate->createdBy()->value] ?? null,
            'created_at' => $local($certificate->createdAt()),
            'updated_at' => $local($certificate->updatedAt()),
            'issued' => $issuedAt === null || $issued === null ? null : ['at' => $local($issuedAt), ...$issued->toArray()],
            'annulled' => $annulledBy === null || $annulledAt === null || $annulReason === null ? null : [
                'by' => $annulledBy->value,
                'by_name' => $names[$annulledBy->value] ?? null,
                'at' => $local($annulledAt),
                'reason' => $annulReason->value,
            ],
            'may_edit' => $certificate->isDraft(),
            'may_issue' => $certificate->isDraft() && $mine,
            'may_annul' => $issuedOpen && ($mine || $actor->titular),
            'version' => $certificate->version(),
        ];
    }

    /**
     * Every user a list of certificates names.
     *
     * @param  list<Certificate>  $certificates
     * @return list<string>
     */
    public static function userIdsOf(array $certificates): array
    {
        $ids = [];

        foreach ($certificates as $certificate) {
            $ids[$certificate->professionalId()->value] = true;
            $ids[$certificate->createdBy()->value] = true;

            if ($certificate->cidConsent() !== null) {
                $ids[$certificate->cidConsent()->by->value] = true;
            }

            if ($certificate->annulledBy() !== null) {
                $ids[$certificate->annulledBy()->value] = true;
            }
        }

        return array_map(strval(...), array_keys($ids));
    }
}
