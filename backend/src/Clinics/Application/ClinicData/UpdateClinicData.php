<?php

declare(strict_types=1);

namespace OdontoApp\Clinics\Application\ClinicData;

use OdontoApp\Clinics\Domain\ClinicRepository;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;

/**
 * The titular edits the data the clinic shows (RN-IAM-007): trade name,
 * commercial phone, commercial address and time zone. The contractor, the
 * fiscal address and the e-mail of the invoice change only in the backoffice
 * (RN-BKO-022). The time zone counts from the next request.
 */
#[NoPermissionRequired(reason: 'A prerogative of the titular, not a key of the catalog (RN-IAM-007); checked here.')]
final readonly class UpdateClinicData
{
    public function __construct(
        private ClinicRepository $clinics,
        private TransactionManager $transactions,
        private AuditTrail $audit,
        private Clock $clock,
    ) {}

    /**
     * @throws DomainException CLINIC_DATA_TITULAR_ONLY, VALIDATION_FAILED, CLINIC_NOT_FOUND or VERSION_CONFLICT
     */
    public function handle(Actor $actor, UpdateClinicDataCommand $command): void
    {
        if (! $actor->titular) {
            throw DomainException::notAllowed('CLINIC_DATA_TITULAR_ONLY', 'Só o titular da conta altera os dados da clínica.');
        }

        $this->transactions->transactional(function () use ($actor, $command): void {
            $clinic = $this->clinics->get($actor->clinicId);
            $profile = $clinic->profile()->withShownData(
                $command->tradeName,
                $command->commercialPhone,
                $command->commercialAddress,
                $command->timeZone,
            );
            $clinic->updateProfile($profile, $this->clock->now());
            $this->clinics->save($clinic);

            $this->audit->record(new AuditEntry('clinics.profile_updated', 'clinics.clinic', $clinic->id(), $actor->userId));
        });
    }
}
