<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Interfaces\Http\Controllers;

use Illuminate\Http\Request;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Application\ShowInvoices\DownloadFiscalNote;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * GET /api/v1/subscription/invoices/{invoice}/fiscal-note/{kind}/content?expires=…&signature=…:
 * the file, always as a download and never cached (RN-ASS-057, ADR-0017 §3).
 */
final readonly class FiscalNoteContentController
{
    public function __construct(
        private DownloadFiscalNote $download,
        private CurrentActor $actor,
    ) {}

    public function __invoke(Request $request, string $invoice, string $kind): StreamedResponse
    {
        $download = $this->download->handle($this->actor->get(), new Uuid($invoice), $kind, self::text($request, 'expires'), self::text($request, 'signature'));
        $name = (string) preg_replace('/[^A-Za-z0-9._-]/', '_', $download->name);

        return new StreamedResponse(static function () use ($download): void {
            fpassthru($download->contents);
            fclose($download->contents);
        }, 200, [
            'Content-Type' => $download->mediaType,
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $name),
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
