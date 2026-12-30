<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Domain\Invoice;

/** The files of an NFS-e (RN-ASS-057), known by their first bytes, never by the name. */
enum FiscalFileKind: string
{
    case Pdf = 'pdf';
    case Xml = 'xml';

    public const int MAX_BYTES = 5 * 1024 * 1024;

    public const int HEAD_BYTES = 64;

    public function mediaType(): string
    {
        return match ($this) {
            self::Pdf => 'application/pdf',
            self::Xml => 'application/xml',
        };
    }

    public function matches(string $head): bool
    {
        return match ($this) {
            self::Pdf => str_starts_with($head, '%PDF-'),
            self::Xml => preg_match('/^(?:\xEF\xBB\xBF)?\s*<(?:\?xml\s|(?!html\b|script\b|svg\b)[A-Za-z_])/i', $head) === 1,
        };
    }
}
