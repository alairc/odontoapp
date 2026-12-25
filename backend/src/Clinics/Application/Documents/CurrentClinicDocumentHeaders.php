<?php

declare(strict_types=1);

namespace OdontoApp\Clinics\Application\Documents;

use OdontoApp\Clinics\Contracts\Documents\ClinicDocumentHeader;
use OdontoApp\Clinics\Contracts\Documents\ClinicDocumentHeaders;
use OdontoApp\Clinics\Contracts\Documents\DocumentAddress;
use OdontoApp\Clinics\Contracts\Documents\DocumentImage;
use OdontoApp\Clinics\Domain\ClinicRepository;
use OdontoApp\Clinics\Domain\Documents\DocumentSettingsRepository;
use OdontoApp\Clinics\Domain\Logo\ClinicLogoRepository;
use OdontoApp\Shared\Application\Storage\FileStorage;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** The document header from Dados da clínica, the logo and the paper the clinic chose (RN-PRO-044, RN-PRO-045). */
final readonly class CurrentClinicDocumentHeaders implements ClinicDocumentHeaders
{
    public function __construct(
        private ClinicRepository $clinics,
        private DocumentSettingsRepository $settings,
        private ClinicLogoRepository $logos,
        private FileStorage $storage,
    ) {}

    public function header(Uuid $clinicId): ClinicDocumentHeader
    {
        $profile = $this->clinics->get($clinicId)->profile();
        $address = $profile->commercialAddress;

        return new ClinicDocumentHeader(
            $profile->tradeName->value,
            $profile->commercialPhone->formatted(),
            new DocumentAddress(
                $address->street->value,
                $address->number->value,
                $address->complement?->value,
                $address->district->value,
                $address->city->value,
                $address->state->value,
                $address->cep->formatted(),
            ),
            $this->settings->paperSizeOf($clinicId),
        );
    }

    public function logo(Uuid $clinicId): ?DocumentImage
    {
        $logo = $this->logos->find($clinicId);

        if ($logo === null) {
            return null;
        }

        $stream = $this->storage->read($logo->storageKey());

        try {
            return new DocumentImage($logo->type->mediaType(), (string) stream_get_contents($stream));
        } finally {
            fclose($stream);
        }
    }
}
