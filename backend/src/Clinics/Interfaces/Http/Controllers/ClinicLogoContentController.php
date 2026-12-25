<?php

declare(strict_types=1);

namespace OdontoApp\Clinics\Interfaces\Http\Controllers;

use Illuminate\Http\Request;
use OdontoApp\Clinics\Application\Logo\DownloadClinicLogo;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * GET /api/v1/clinic/logo/{logo}/content?expires=…&signature=…: the logo
 * image, streamed, never cached (ADR-0017 §3).
 */
final readonly class ClinicLogoContentController
{
    public function __construct(
        private DownloadClinicLogo $download,
        private CurrentActor $actor,
    ) {}

    public function __invoke(Request $request, string $logo): StreamedResponse
    {
        $download = $this->download->handle($this->actor->get(), new Uuid($logo), self::text($request, 'expires'), self::text($request, 'signature'));

        return new StreamedResponse(static function () use ($download): void {
            fpassthru($download->contents);
            fclose($download->contents);
        }, 200, [
            'Content-Type' => $download->mediaType,
            'Content-Length' => (string) $download->sizeBytes,
            'Content-Disposition' => 'inline',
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
