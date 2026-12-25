<?php

declare(strict_types=1);

use Tests\Architecture\Support\Codebase;

/*
 * ADR-0008, conformity: PDFs come only from the Gotenberg, through the
 * DocumentRenderer port, implemented only in the Shared.
 */

test('ADR-0008: no PDF library in composer.json; the Gotenberg renders every PDF', function (): void {
    /** @var array{require?: array<string, string>, require-dev?: array<string, string>} $composer */
    $composer = json_decode((string) file_get_contents(Codebase::root().'/composer.json'), true, flags: JSON_THROW_ON_ERROR);
    $packages = array_keys([...($composer['require'] ?? []), ...($composer['require-dev'] ?? [])]);

    $pdf = array_values(array_filter(
        $packages,
        static fn (string $package): bool => preg_match('/pdf|snappy|browsershot|wkhtml|chrome-php|puppeteer|gotenberg/i', $package) === 1,
    ));

    expect($packages)->toContain('laravel/framework')
        ->and($pdf)->toBe([]);
});

test('ADR-0008: the DocumentRenderer port is implemented only in Shared\Infrastructure\Documents', function (): void {
    $implementations = [];
    foreach (Codebase::applicationCode() as $file) {
        $code = (string) file_get_contents(Codebase::root().'/'.$file);
        if (preg_match('/\bimplements\b[^{]*\bDocumentRenderer\b/', $code) === 1) {
            $implementations[] = $file;
        }
    }

    expect($implementations)->toBe(['src/Shared/Infrastructure/Documents/GotenbergDocumentRenderer.php']);
});
