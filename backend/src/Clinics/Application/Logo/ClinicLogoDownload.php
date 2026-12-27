<?php

declare(strict_types=1);

namespace OdontoApp\Clinics\Application\Logo;

/** The image of a logo, ready to stream. */
final readonly class ClinicLogoDownload
{
    /**
     * @param  resource  $contents
     */
    public function __construct(
        public mixed $contents,
        public string $mediaType,
        public int $sizeBytes,
    ) {}
}
