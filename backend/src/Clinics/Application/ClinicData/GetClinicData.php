<?php

declare(strict_types=1);

namespace OdontoApp\Clinics\Application\ClinicData;

use OdontoApp\Clinics\Domain\ClinicRepository;
use OdontoApp\Clinics\Domain\Documents\DocumentSettingsRepository;
use OdontoApp\Clinics\Domain\Logo\ClinicLogoRepository;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Domain\Error\DomainException;

/** The data of the actor's clinic: everyone in the clinic reads it; only the titular edits (RN-IAM-007). */
#[NoPermissionRequired(reason: 'Every member reads the data of their own clinic; editing is the titular\'s prerogative (RN-IAM-007).')]
final readonly class GetClinicData
{
    public function __construct(
        private ClinicRepository $clinics,
        private ClinicLogoRepository $logos,
        private DocumentSettingsRepository $documentSettings,
    ) {}

    /**
     * @throws DomainException CLINIC_NOT_FOUND
     */
    public function handle(Actor $actor): ClinicDataView
    {
        return ClinicDataView::of(
            $this->clinics->get($actor->clinicId),
            $actor->titular,
            $this->logos->find($actor->clinicId),
            $this->documentSettings->paperSizeOf($actor->clinicId),
        );
    }
}
