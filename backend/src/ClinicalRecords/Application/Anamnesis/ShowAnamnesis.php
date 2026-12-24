<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Anamnesis;

use DateTimeInterface;
use OdontoApp\ClinicalRecords\Contracts\Permissions;
use OdontoApp\ClinicalRecords\Domain\Anamnesis\AnamnesisLinkRepository;
use OdontoApp\ClinicalRecords\Domain\Anamnesis\AnamnesisRepository;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The anamnesis of a patient, with clinical.view: the current version with its
 * answers, or null when there is none ("sem anamnese", RN-PRO-013), and every
 * version, newest first (RN-PRO-012), and the patient's open link, if any
 * (RN-PRO-016, D-081), without its URL, which is shown only when issued.
 * Reading is audited without the answers (RN-GER-009, ADR-0010).
 *
 * @phpstan-import-type AnamnesisData from AnamnesisView
 */
#[RequiresPermission(Permissions::CLINICAL_VIEW)]
final readonly class ShowAnamnesis
{
    public function __construct(
        private Authorizer $authorizer,
        private AnamnesisDesk $desk,
        private AnamnesisRepository $anamneses,
        private AnamnesisLinkRepository $links,
        private AuditTrail $audit,
        private Clock $clock,
    ) {}

    /**
     * @return array{current: AnamnesisData|null, versions: list<AnamnesisData>, link: array{id: string, issued_at: string, expires_at: string, expired: bool}|null}
     *
     * @throws DomainException FORBIDDEN or PATIENT_NOT_FOUND
     */
    public function handle(Actor $actor, Uuid $patientId): array
    {
        $this->authorizer->check($actor, new Permission(Permissions::CLINICAL_VIEW));
        $this->desk->assertActivePatient($patientId);

        $versions = $this->anamneses->ofPatient($patientId);

        $this->audit->record(new AuditEntry('clinical.anamnesis_viewed', 'patients.patient', $patientId, $actor->userId, [
            'versions' => count($versions),
        ]));

        $link = $this->links->openOf($patientId);
        $now = $this->clock->now();

        return [
            'current' => $versions === [] ? null : $this->desk->view($versions[0], $actor, true),
            'versions' => $this->desk->history($versions, $actor),
            'link' => $link === null ? null : [
                'id' => $link->id()->value,
                'issued_at' => $link->issuedAt()->setTimezone($now->getTimezone())->format(DateTimeInterface::ATOM),
                'expires_at' => $link->expiresAt()->setTimezone($now->getTimezone())->format(DateTimeInterface::ATOM),
                'expired' => ! $link->opensAt($now),
            ],
        ];
    }
}
