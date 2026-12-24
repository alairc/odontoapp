<?php

declare(strict_types=1);

use OdontoApp\Patients\Application\ListPatients\PatientCursor;
use OdontoApp\Patients\Application\ListPatients\SearchTerm;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/*
 * The term of the patient search (RN-PAC-020) and the cursor of the list
 * (ADR-0002 §2, RN-GER-007).
 */

mutates(SearchTerm::class, PatientCursor::class);

test('RN-PAC-020: the term is trimmed and its inner spaces collapsed', function (): void {
    $term = new SearchTerm("  Ana \t  Maria  ");

    expect($term->text)->toBe('Ana Maria')
        ->and($term->length())->toBe(9)
        ->and($term->isEmpty())->toBeFalse()
        ->and((new SearchTerm('   '))->isEmpty())->toBeTrue();
});

test('RN-PAC-020: a term of digits and mask characters keeps its digits', function (string $text, string $digits): void {
    expect((new SearchTerm($text))->digits)->toBe($digits);
})->with([
    ['529.982.247-25', '52998224725'],
    ['(11) 98765-4321', '11987654321'],
    ['12.345.678/0001-90', '12345678000190'],
    ['529', '529'],
]);

test('RN-PAC-020: a term with letters has no digits to search', function (string $text): void {
    expect((new SearchTerm($text))->digits)->toBe('');
})->with(['Ana 529', 'ana@529.com', '529a', '', '...']);

test('RN-PAC-020: a term of mask characters only has no digits', function (): void {
    expect((new SearchTerm('.-()'))->digits)->toBe('');
});

test('RN-PAC-020: the term is cut at 150 characters', function (): void {
    expect((new SearchTerm(str_repeat('á', 200)))->length())->toBe(SearchTerm::MAX_LENGTH);
});

test('RN-GER-007: the cursor goes and comes back the same, in UTC with microseconds', function (): void {
    $cursor = new PatientCursor(new DateTimeImmutable('2026-12-01 07:00:00.123456-03:00'), new Uuid('0193b4c2-0000-7000-8000-00000000beef'));

    $back = PatientCursor::decode($cursor->encode());

    expect($back->registeredAt->format('Y-m-d H:i:s.u P'))->toBe('2026-12-01 10:00:00.123456 +00:00')
        ->and($back->patientId->value)->toBe('0193b4c2-0000-7000-8000-00000000beef')
        ->and($cursor->encode())->toMatch('/^[A-Za-z0-9_-]+$/');
});

test('RN-GER-007: a cursor the server did not give is CURSOR_INVALID', function (string $encoded): void {
    expect(fn () => PatientCursor::decode($encoded))->toThrow(DomainException::class, 'A página pedida não existe');
})->with([
    'empty' => '',
    'not base64' => '***',
    'three parts' => rtrim(base64_encode('2026-12-01T10:00:00.000000+00:00|a|b'), '='),
    'date only' => rtrim(base64_encode('2026-12-01|0193b4c2-0000-7000-8000-00000000beef'), '='),
    'bad id' => rtrim(base64_encode('2026-12-01T10:00:00.000000+00:00|abc'), '='),
]);
