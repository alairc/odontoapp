<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Domain\Exams;

/**
 * The kinds of exam result file accepted (RN-PRO-031): JPEG, PNG, HEIC, PDF
 * and DICOM, told by the first bytes of the content, never by the name.
 * Only JPEG and PNG have a thumbnail (RN-PRO-032, D-078).
 */
enum ExamFileType: string
{
    case Jpeg = 'jpeg';
    case Png = 'png';
    case Heic = 'heic';
    case Pdf = 'pdf';
    case Dicom = 'dicom';

    /** How many leading bytes detect() needs: the DICOM marker sits at 128 to 131. */
    public const int HEAD_BYTES = 512;

    /** ISO-BMFF brands of HEIF/HEIC images. */
    private const array HEIF_BRANDS = ['heic', 'heix', 'hevc', 'hevx', 'heim', 'heis', 'mif1', 'msf1'];

    /** The type of a content by its first bytes, or null when none of the accepted ones. */
    public static function detect(string $head): ?self
    {
        return match (true) {
            str_starts_with($head, "\xFF\xD8\xFF") => self::Jpeg,
            str_starts_with($head, "\x89PNG\r\n\x1A\n") => self::Png,
            str_starts_with($head, '%PDF-') => self::Pdf,
            substr($head, 128, 4) === 'DICM' => self::Dicom,
            self::isHeif($head) => self::Heic,
            default => null,
        };
    }

    public function mediaType(): string
    {
        return match ($this) {
            self::Jpeg => 'image/jpeg',
            self::Png => 'image/png',
            self::Heic => 'image/heic',
            self::Pdf => 'application/pdf',
            self::Dicom => 'application/dicom',
        };
    }

    /** JPEG and PNG show a thumbnail; the others an icon and a download button (D-078). */
    public function previewable(): bool
    {
        return $this === self::Jpeg || $this === self::Png;
    }

    /** Opened in the browser (images with a thumbnail, PDF) rather than downloaded. */
    public function inline(): bool
    {
        return $this->previewable() || $this === self::Pdf;
    }

    /** An ISO-BMFF "ftyp" box whose major or a compatible brand is HEIF. */
    private static function isHeif(string $head): bool
    {
        if (substr($head, 4, 4) !== 'ftyp') {
            return false;
        }

        $size = unpack('N', substr($head, 0, 4));
        $end = min(is_array($size) ? (int) $size[1] : 0, strlen($head));
        $brands = [substr($head, 8, 4)];

        for ($offset = 16; $offset + 4 <= $end; $offset += 4) {
            $brands[] = substr($head, $offset, 4);
        }

        return array_intersect($brands, self::HEIF_BRANDS) !== [];
    }
}
