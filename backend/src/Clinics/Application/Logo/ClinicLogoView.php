<?php

declare(strict_types=1);

namespace OdontoApp\Clinics\Application\Logo;

use DateTimeInterface;
use DateTimeZone;
use OdontoApp\Clinics\Domain\Logo\ClinicLogo;

/**
 * The logo as the application shows it: what it is, never where it is kept.
 * The image itself comes by a signed link (IssueClinicLogoLink).
 *
 * @phpstan-type ClinicLogoData array{id: string, type: string, media_type: string, size_bytes: int, uploaded_at: string}
 */
final class ClinicLogoView
{
    /**
     * @return ClinicLogoData
     */
    public static function of(ClinicLogo $logo, DateTimeZone $timeZone): array
    {
        return [
            'id' => $logo->id->value,
            'type' => $logo->type->value,
            'media_type' => $logo->type->mediaType(),
            'size_bytes' => $logo->sizeBytes,
            'uploaded_at' => $logo->uploadedAt->setTimezone($timeZone)->format(DateTimeInterface::ATOM),
        ];
    }
}
