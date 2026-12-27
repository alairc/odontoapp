<?php

declare(strict_types=1);

namespace OdontoApp\Clinics\Domain\Logo;

/**
 * The image types a logo may have (D-082): PNG or JPEG, told by the first
 * bytes, never by the name or by what the browser says.
 */
enum LogoType: string
{
    case Png = 'png';
    case Jpeg = 'jpeg';

    /** How many bytes from the start are enough to tell the type. */
    public const int HEAD_BYTES = 8;

    public static function detect(string $head): ?self
    {
        return match (true) {
            str_starts_with($head, "\x89PNG\r\n\x1A\n") => self::Png,
            str_starts_with($head, "\xFF\xD8\xFF") => self::Jpeg,
            default => null,
        };
    }

    public function mediaType(): string
    {
        return match ($this) {
            self::Png => 'image/png',
            self::Jpeg => 'image/jpeg',
        };
    }
}
