<?php

declare(strict_types=1);

namespace OdontoApp\Clinics\Domain\Logo;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\StorageKey;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The logo of a clinic (RN-PRO-044, D-075): a PNG or JPEG image up to 2 MB,
 * sent by the titular, outside the quota of the exams (D-082). A clinic has
 * one logo at most; a new one replaces it whole, under a new ID and a new
 * object, and the old object is deleted.
 */
final readonly class ClinicLogo
{
    /** 2 MB (D-082). */
    public const int MAX_BYTES = 2_097_152;

    /** Where the objects live in the clinic's storage (ADR-0017 §5). */
    public const string STORAGE_AREA = 'clinics/logo';

    private function __construct(
        public Uuid $id,
        public Uuid $clinicId,
        public LogoType $type,
        public int $sizeBytes,
        public Uuid $uploadedBy,
        public DateTimeImmutable $uploadedAt,
    ) {}

    /**
     * @throws DomainException CLINIC_LOGO_EMPTY or CLINIC_LOGO_TOO_LARGE
     */
    public static function upload(Uuid $id, Uuid $clinicId, LogoType $type, int $sizeBytes, Uuid $by, DateTimeImmutable $at): self
    {
        self::assertSize($sizeBytes);

        return new self($id, $clinicId, $type, $sizeBytes, $by, $at);
    }

    public static function restore(Uuid $id, Uuid $clinicId, LogoType $type, int $sizeBytes, Uuid $uploadedBy, DateTimeImmutable $uploadedAt): self
    {
        return new self($id, $clinicId, $type, $sizeBytes, $uploadedBy, $uploadedAt);
    }

    /**
     * @throws DomainException CLINIC_LOGO_EMPTY or CLINIC_LOGO_TOO_LARGE
     */
    public static function assertSize(int $sizeBytes): void
    {
        if ($sizeBytes < 1) {
            throw DomainException::businessRule('CLINIC_LOGO_EMPTY', 'A imagem está vazia.');
        }

        if ($sizeBytes > self::MAX_BYTES) {
            throw DomainException::businessRule('CLINIC_LOGO_TOO_LARGE', 'O logotipo pode ter no máximo 2 MB.');
        }
    }

    public function storageKey(): StorageKey
    {
        return new StorageKey($this->clinicId, self::STORAGE_AREA, $this->id);
    }
}
