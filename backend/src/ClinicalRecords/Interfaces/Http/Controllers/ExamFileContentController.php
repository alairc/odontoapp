<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Controllers;

use Illuminate\Http\Request;
use OdontoApp\ClinicalRecords\Application\Exams\DownloadExamFile;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * GET /api/v1/exam-files/{file}/content?expires=…&signature=…: the bytes of a
 * result file, streamed, never cached (ADR-0017 §3).
 */
final readonly class ExamFileContentController
{
    public function __construct(
        private DownloadExamFile $download,
        private CurrentActor $actor,
    ) {}

    public function __invoke(Request $request, string $file): StreamedResponse
    {
        $download = $this->download->handle($this->actor->get(), new Uuid($file), self::text($request, 'expires'), self::text($request, 'signature'));
        $fallback = (string) preg_replace('/[^\x20-\x7E]|[%\/\\\\]/u', '_', $download->name);

        return new StreamedResponse(static function () use ($download): void {
            fpassthru($download->contents);
            fclose($download->contents);
        }, 200, [
            'Content-Type' => $download->mediaType,
            'Content-Length' => (string) $download->sizeBytes,
            'Content-Disposition' => HeaderUtils::makeDisposition($download->inline ? HeaderUtils::DISPOSITION_INLINE : HeaderUtils::DISPOSITION_ATTACHMENT, $download->name, $fallback),
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private static function text(Request $request, string $key): ?string
    {
        $value = $request->input($key);

        return is_string($value) ? $value : null;
    }
}
