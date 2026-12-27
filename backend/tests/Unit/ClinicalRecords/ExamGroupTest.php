<?php

declare(strict_types=1);

use OdontoApp\ClinicalRecords\Domain\Exams\CatalogExam;
use OdontoApp\ClinicalRecords\Domain\Exams\DefaultExamGroups;
use OdontoApp\ClinicalRecords\Domain\Exams\ExamGroup;
use OdontoApp\ClinicalRecords\Domain\ValueObject\CatalogName;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

mutates(ExamGroup::class, CatalogExam::class, CatalogName::class, DefaultExamGroups::class);

function examUuid(int $n): Uuid
{
    return new Uuid(sprintf('01940000-0000-7000-8000-%012d', $n));
}

function storedGroup(array $exams = []): ExamGroup
{
    $list = [];
    foreach ($exams as $n => [$name, $active]) {
        $list[] = new CatalogExam(examUuid($n), CatalogName::exam($name), $active);
    }

    return ExamGroup::restore(examUuid(900), examUuid(901), CatalogName::group('Radiografias'), $list, 1);
}

function domainCode(callable $call): string
{
    try {
        $call();
    } catch (DomainException $e) {
        return $e->errorCode.($e->violations === [] ? '' : ':'.$e->violations[0]->code);
    }

    return 'no error';
}

test('RN-PRO-020: an exam name has 5 to 200 characters, on one line, spaces collapsed', function (): void {
    expect(CatalogName::exam("  Radiografia \n  panorâmica ")->value)->toBe('Radiografia panorâmica')
        ->and(CatalogName::exam('Raios')->value)->toBe('Raios')
        ->and(CatalogName::exam(str_repeat('é', 200))->value)->toBe(str_repeat('é', 200))
        ->and(domainCode(fn () => CatalogName::exam('   ')))->toBe('CATALOG_NAME_REQUIRED')
        ->and(domainCode(fn () => CatalogName::exam('Raio')))->toBe('CATALOG_NAME_TOO_SHORT')
        ->and(domainCode(fn () => CatalogName::exam(str_repeat('é', 201))))->toBe('CATALOG_NAME_TOO_LONG');
});

test('RN-PRO-020: a group name has 1 to 100 characters', function (): void {
    expect(CatalogName::group('X')->value)->toBe('X')
        ->and(CatalogName::group(str_repeat('a', 100))->value)->toBe(str_repeat('a', 100))
        ->and(domainCode(fn () => CatalogName::group('')))->toBe('CATALOG_NAME_REQUIRED')
        ->and(domainCode(fn () => CatalogName::group(str_repeat('a', 101))))->toBe('CATALOG_NAME_TOO_LONG');
});

test('RN-PRO-020: the name key ignores case and accents', function (): void {
    expect(CatalogName::group('Tomografia Cônica')->key())->toBe('tomografia conica')
        ->and(CatalogName::exam('RADIOGRAFIA PANORÂMICA')->key())->toBe(CatalogName::exam('radiografia panoramica')->key());
});

test('RN-PRO-020: an added exam is active and the group lists its exams by name', function (): void {
    $group = storedGroup([1 => ['Radiografia periapical', true]]);

    $added = $group->addExam(1, examUuid(2), CatalogName::exam('Radiografia oclusal'));

    expect($added->active)->toBeTrue()
        ->and(array_map(static fn (CatalogExam $exam): string => $exam->name->value, $group->exams()))
        ->toBe(['Radiografia oclusal', 'Radiografia periapical']);
});

test('RN-PRO-020: two exams of a group never share a name, case and accents ignored', function (): void {
    $group = storedGroup([1 => ['Radiografia panorâmica', true], 2 => ['Radiografia oclusal', true]]);

    expect(domainCode(fn () => $group->addExam(1, examUuid(3), CatalogName::exam('RADIOGRAFIA PANORAMICA'))))->toBe('VALIDATION_FAILED:CATALOG_EXAM_DUPLICATED')
        ->and(domainCode(fn () => $group->changeExam(1, examUuid(2), CatalogName::exam('radiografia panorâmica'), true)))->toBe('VALIDATION_FAILED:CATALOG_EXAM_DUPLICATED');

    // Its own name, with another spelling, is fine.
    expect($group->changeExam(1, examUuid(1), CatalogName::exam('Radiografia Panorâmica'), false)->name->value)->toBe('Radiografia Panorâmica');
});

test('RN-PRO-020: an exam is renamed, inactivated and reactivated, never removed', function (): void {
    $group = storedGroup([1 => ['Radiografia panorâmica', true]]);

    $group->changeExam(1, examUuid(1), CatalogName::exam('Panorâmica digital'), false);
    expect($group->exam(examUuid(1))->active)->toBeFalse()
        ->and($group->exams())->toHaveCount(1);

    $group->changeExam(1, examUuid(1), CatalogName::exam('Panorâmica digital'), true);
    expect($group->exam(examUuid(1)))->toEqual(new CatalogExam(examUuid(1), CatalogName::exam('Panorâmica digital'), true));
});

test('RN-PRO-020: an exam of another group is not found', function (): void {
    $group = storedGroup([1 => ['Radiografia panorâmica', true]]);

    expect(domainCode(fn () => $group->changeExam(1, examUuid(7), CatalogName::exam('Radiografia oclusal'), true)))->toBe('CATALOG_EXAM_NOT_FOUND')
        ->and(domainCode(fn () => $group->exam(examUuid(7))))->toBe('CATALOG_EXAM_NOT_FOUND');
});

test('RN-PRO-020: a group holds up to 200 exams', function (): void {
    $exams = [];
    for ($n = 1; $n < ExamGroup::MAX_EXAMS; $n++) {
        $exams[$n] = ["Exame número {$n}", true];
    }
    $group = storedGroup($exams);

    $group->addExam(1, examUuid(200), CatalogName::exam('Exame número 200'));

    expect($group->exams())->toHaveCount(200)
        ->and(domainCode(fn () => $group->addExam(1, examUuid(201), CatalogName::exam('Exame número 201'))))->toBe('EXAM_GROUP_EXAMS_LIMIT');
});

test('D-082: only an empty group may be removed, inactive exams included', function (): void {
    storedGroup()->assertRemovable(1);

    expect(domainCode(fn () => storedGroup([1 => ['Radiografia oclusal', false]])->assertRemovable(1)))->toBe('EXAM_GROUP_NOT_EMPTY');
});

test('RN-PRO-020: every change checks the version the user saw', function (): void {
    $group = storedGroup([1 => ['Radiografia oclusal', true]]);

    expect(domainCode(fn () => $group->rename(2, CatalogName::group('Raios X'))))->toBe('VERSION_CONFLICT')
        ->and(domainCode(fn () => $group->addExam(2, examUuid(2), CatalogName::exam('Radiografia periapical'))))->toBe('VERSION_CONFLICT')
        ->and(domainCode(fn () => $group->changeExam(2, examUuid(1), CatalogName::exam('Radiografia oclusal'), false)))->toBe('VERSION_CONFLICT')
        ->and(domainCode(fn () => storedGroup()->assertRemovable(2)))->toBe('VERSION_CONFLICT');

    $group->rename(1, CatalogName::group('Raios X'));
    expect($group->name()->value)->toBe('Raios X');
});

test('D-082: a new group starts empty, and the defaults are the legacy groups without the repeated one', function (): void {
    $group = ExamGroup::create(examUuid(1), examUuid(2), CatalogName::group('Cirúrgico'));

    expect($group->exams())->toBe([])
        ->and($group->version())->toBe(0)
        ->and($group->id())->toEqual(examUuid(1))
        ->and($group->clinicId())->toEqual(examUuid(2))
        ->and(DefaultExamGroups::names())->toBe(['Radiografias', 'Digitalizações', 'Fotografias', 'Tomografia', 'Cirúrgico']);
});
