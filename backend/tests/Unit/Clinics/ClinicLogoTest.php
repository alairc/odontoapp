<?php

declare(strict_types=1);

use OdontoApp\Clinics\Domain\Logo\ClinicLogo;
use OdontoApp\Clinics\Domain\Logo\LogoType;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/* The clinic's logo (RN-PRO-044, D-082): PNG or JPEG by the content, up to 2 MB. */

mutates(LogoType::class, ClinicLogo::class);

function logoUuid(int $n): Uuid
{
    return new Uuid(sprintf('0194d1a0-0000-7000-8000-%012d', $n));
}

function logoError(Closure $call): DomainException
{
    try {
        $call();
    } catch (DomainException $error) {
        return $error;
    }

    throw new LogicException('Expected a DomainException.');
}

test('D-082: the type of a logo comes from the first bytes, PNG or JPEG only', function (string $head, ?LogoType $type): void {
    expect(LogoType::detect($head))->toBe($type);
})->with([
    'PNG' => ["\x89PNG\r\n\x1A\n\x00\x00", LogoType::Png],
    'JPEG' => ["\xFF\xD8\xFF\xE0", LogoType::Jpeg],
    'PNG signature cut short' => ["\x89PNG\r\n\x1A", null],
    'JPEG without the third byte' => ["\xFF\xD8\x00", null],
    'PDF' => ['%PDF-1.4', null],
    'GIF' => ['GIF89a', null],
    'empty' => ['', null],
]);

test('D-082: the media type follows the logo type', function (): void {
    expect(LogoType::Png->mediaType())->toBe('image/png')
        ->and(LogoType::Jpeg->mediaType())->toBe('image/jpeg')
        ->and(LogoType::HEAD_BYTES)->toBe(8);
});

test('D-082: a logo has from 1 byte to 2 MB', function (): void {
    $at = new DateTimeImmutable('2026-12-24 12:00:00+00:00');
    $upload = fn (int $size): ClinicLogo => ClinicLogo::upload(logoUuid(1), logoUuid(2), LogoType::Png, $size, logoUuid(3), $at);

    expect($upload(1)->sizeBytes)->toBe(1)
        ->and($upload(2_097_152)->sizeBytes)->toBe(ClinicLogo::MAX_BYTES)
        ->and(logoError(fn () => $upload(0))->errorCode)->toBe('CLINIC_LOGO_EMPTY')
        ->and(logoError(fn () => $upload(2_097_153))->errorCode)->toBe('CLINIC_LOGO_TOO_LARGE')
        ->and(logoError(fn () => $upload(2_097_153))->getMessage())->toBe('O logotipo pode ter no máximo 2 MB.')
        ->and(logoError(fn () => $upload(0))->getMessage())->toBe('A imagem está vazia.');
});

test('D-082: the logo object lives under the clinic, in clinics/logo, by the logo ID (ADR-0017 §5)', function (): void {
    $at = new DateTimeImmutable('2026-12-24 12:00:00+00:00');
    $logo = ClinicLogo::upload(logoUuid(1), logoUuid(2), LogoType::Jpeg, 10, logoUuid(3), $at);

    expect((string) $logo->storageKey())->toBe(logoUuid(2)->value.'/clinics/logo/'.logoUuid(1)->value)
        ->and($logo->uploadedBy->equals(logoUuid(3)))->toBeTrue()
        ->and($logo->uploadedAt)->toBe($at)
        ->and($logo->type)->toBe(LogoType::Jpeg);

    $restored = ClinicLogo::restore(logoUuid(1), logoUuid(2), LogoType::Png, 5, logoUuid(3), $at);

    expect($restored->sizeBytes)->toBe(5)->and($restored->type)->toBe(LogoType::Png);
});
