<?php

declare(strict_types=1);

namespace OdontoApp\Clinics\Application\Logo;

use OdontoApp\Clinics\Domain\Logo\ClinicLogoRepository;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Application\Storage\FileStorage;
use OdontoApp\Shared\Application\Storage\SignedLinks;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The image of the clinic's logo, by a signed link still valid and the
 * session of a user of the clinic (ADR-0017 §3): a link altered or expired is
 * refused (403); a logo of another clinic, or replaced, is not found (404).
 * Not audited: a logo is not a record of the patients (T-211).
 */
#[NoPermissionRequired(reason: 'Every member sees the logo of their own clinic, as the rest of its data (RN-IAM-007).')]
final readonly class DownloadClinicLogo
{
    public function __construct(
        private ClinicLogoRepository $logos,
        private FileStorage $storage,
        private SignedLinks $links,
    ) {}

    /**
     * @throws DomainException CLINIC_LOGO_LINK_INVALID (403), CLINIC_LOGO_NOT_FOUND, FILE_NOT_STORED or FILE_STORAGE_UNAVAILABLE
     */
    public function handle(Actor $actor, Uuid $logoId, ?string $expires, ?string $signature): ClinicLogoDownload
    {
        if (! $this->links->verify(IssueClinicLogoLink::resource($logoId), $expires ?? '', $signature ?? '')) {
            throw DomainException::notAllowed('CLINIC_LOGO_LINK_INVALID', 'O link do logotipo expirou ou não é válido. Abra a página de novo.');
        }

        $logo = $this->logos->find($actor->clinicId);

        if ($logo === null || ! $logo->id->equals($logoId)) {
            throw DomainException::notFound('CLINIC_LOGO_NOT_FOUND', 'A clínica não tem logotipo.');
        }

        return new ClinicLogoDownload($this->storage->read($logo->storageKey()), $logo->type->mediaType(), $logo->sizeBytes);
    }
}
