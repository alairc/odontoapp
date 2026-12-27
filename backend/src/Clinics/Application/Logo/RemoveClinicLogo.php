<?php

declare(strict_types=1);

namespace OdontoApp\Clinics\Application\Logo;

use OdontoApp\Clinics\Domain\Logo\ClinicLogoRepository;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Application\Storage\FileStorage;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use Throwable;

/**
 * The titular removes the clinic's logo (D-082): the row goes and, once that
 * is recorded, the object too. Documents are then issued without a logo.
 */
#[NoPermissionRequired(reason: 'A prerogative of the titular, not a key of the catalog (RN-IAM-007, D-082); checked here.')]
final readonly class RemoveClinicLogo
{
    public function __construct(
        private ClinicLogoRepository $logos,
        private FileStorage $storage,
        private TransactionManager $transactions,
        private AuditTrail $audit,
    ) {}

    /**
     * @throws DomainException CLINIC_DATA_TITULAR_ONLY or CLINIC_LOGO_NOT_FOUND
     */
    public function handle(Actor $actor): void
    {
        if (! $actor->titular) {
            throw DomainException::notAllowed('CLINIC_DATA_TITULAR_ONLY', 'Só o titular da conta altera os dados da clínica.');
        }

        $logo = $this->transactions->transactional(function () use ($actor) {
            $logo = $this->logos->findForUpdate($actor->clinicId)
                ?? throw DomainException::notFound('CLINIC_LOGO_NOT_FOUND', 'A clínica não tem logotipo.');
            $this->logos->remove($actor->clinicId);

            $this->audit->record(new AuditEntry('clinics.logo_removed', 'clinics.clinic', $actor->clinicId, $actor->userId));

            return $logo;
        });

        try {
            $this->storage->delete($logo->storageKey());
        } catch (Throwable) {
            // The object stays without a row and is never shown; a later sweep may remove it (T-211).
        }
    }
}
