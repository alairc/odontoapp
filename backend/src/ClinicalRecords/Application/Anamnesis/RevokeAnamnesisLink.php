<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Anamnesis;

use OdontoApp\ClinicalRecords\Contracts\Permissions;
use OdontoApp\ClinicalRecords\Domain\Anamnesis\AnamnesisLinkRepository;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** Revokes an anamnesis link not yet used (RN-PRO-016), with clinical.write. */
#[RequiresPermission(Permissions::CLINICAL_WRITE)]
final readonly class RevokeAnamnesisLink
{
    public function __construct(
        private Authorizer $authorizer,
        private AnamnesisLinkRepository $links,
        private TransactionManager $transactions,
        private AuditTrail $audit,
        private Clock $clock,
    ) {}

    /**
     * @throws DomainException FORBIDDEN, ANAMNESIS_LINK_NOT_FOUND, ANAMNESIS_LINK_NOT_OPEN or VERSION_CONFLICT
     */
    public function handle(Actor $actor, Uuid $linkId): void
    {
        $this->authorizer->check($actor, new Permission(Permissions::CLINICAL_WRITE));

        $this->transactions->transactional(function () use ($actor, $linkId): void {
            $link = $this->links->get($linkId);
            $link->revoke($actor->userId, $this->clock->now());
            $this->links->save($link);

            $this->audit->record(new AuditEntry('clinical.anamnesis_link_revoked', 'clinical.anamnesis_link', $link->id(), $actor->userId, [
                'patient_id' => $link->patientId()->value,
            ]));
        });
    }
}
