<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http;

use Illuminate\Http\Response;
use OdontoApp\ClinicalRecords\Application\Documents\PrintedDocument;
use Symfony\Component\HttpFoundation\HeaderUtils;

/** A printed document, opened in the browser and never cached (sensitive data, RN-GER-009). */
final class PdfResponse
{
    public static function of(PrintedDocument $document): Response
    {
        return new Response($document->bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Length' => (string) strlen($document->bytes),
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_INLINE, $document->fileName),
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
