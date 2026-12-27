<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Domain\ValueObject;

use Normalizer;

/**
 * The name of an uploaded file as the user's device gave it, made safe to
 * show and to offer back on download: no folders, no control characters, one
 * line, at most 200 characters (the extension kept when it is cut). A blank
 * name becomes "arquivo".
 */
final readonly class FileName
{
    public const int MAX_LENGTH = 200;

    public string $value;

    public function __construct(string $value)
    {
        $normalized = Normalizer::normalize($value, Normalizer::FORM_C);
        $base = basename(str_replace('\\', '/', $normalized === false ? '' : $normalized));
        $clean = trim((string) preg_replace(['/[\x00-\x1F\x7F]/u', '/\s+/u'], ['', ' '], $base));
        $clean = trim($clean, '. ');

        $this->value = $clean === '' ? 'arquivo' : self::cut($clean);
    }

    private static function cut(string $name): string
    {
        if (mb_strlen($name) <= self::MAX_LENGTH) {
            return $name;
        }

        $dot = mb_strrpos($name, '.');
        $extension = $dot === false ? '' : mb_substr($name, $dot);

        if (mb_strlen($extension) > 10) {
            $extension = '';
        }

        return rtrim(mb_substr($name, 0, self::MAX_LENGTH - mb_strlen($extension))).$extension;
    }
}
