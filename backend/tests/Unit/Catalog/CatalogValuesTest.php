<?php

declare(strict_types=1);

use OdontoApp\Catalog\Domain\Groups\ProcedureGroup;
use OdontoApp\Catalog\Domain\PriceTables\PriceTable;
use OdontoApp\Catalog\Domain\Procedures\Procedure;
use OdontoApp\Catalog\Domain\Procedures\ProcedureFilter;
use OdontoApp\Catalog\Domain\ValueObject\CatalogName;
use OdontoApp\Catalog\Domain\ValueObject\ProcedureCode;
use OdontoApp\Catalog\Domain\ValueObject\TussCode;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/* Values and aggregates of the procedure catalog (RN-CAT-001, 002, 013, 016, 017). */

mutates(CatalogName::class, ProcedureCode::class, TussCode::class, ProcedureGroup::class, Procedure::class, PriceTable::class, ProcedureFilter::class);

$id = static fn (string $suffix = '0'): Uuid => new Uuid('01900000-0000-7000-8000-00000000000'.$suffix);
$code = static function (callable $make): string {
    try {
        $make();
    } catch (DomainException $error) {
        return $error->errorCode;
    }

    return 'none';
};

test('RN-CAT-001: a group name has 3 to 100 characters, on one line, and its key ignores case and accents', function () use ($code): void {
    expect(CatalogName::group("  Prótese\n\tdentária ")->value)->toBe('Prótese dentária')
        ->and(CatalogName::group('Prótese Dentária')->key())->toBe('protese dentaria')
        ->and(CatalogName::group('Abc')->value)->toBe('Abc')
        ->and(CatalogName::group(str_repeat('a', 100))->value)->toHaveLength(100)
        ->and($code(static fn () => CatalogName::group('  ')))->toBe('CATALOG_NAME_REQUIRED')
        ->and($code(static fn () => CatalogName::group('Ab')))->toBe('CATALOG_NAME_TOO_SHORT')
        ->and($code(static fn () => CatalogName::group(str_repeat('a', 101))))->toBe('CATALOG_NAME_TOO_LONG');
});

test('RN-CAT-002: a procedure name has 5 to 150 characters; a price table name 3 to 100 (RN-CAT-013)', function () use ($code): void {
    expect(CatalogName::procedure('Exame')->value)->toBe('Exame')
        ->and(CatalogName::procedure(str_repeat('a', 150))->value)->toHaveLength(150)
        ->and($code(static fn () => CatalogName::procedure('Exam')))->toBe('CATALOG_NAME_TOO_SHORT')
        ->and($code(static fn () => CatalogName::procedure(str_repeat('a', 151))))->toBe('CATALOG_NAME_TOO_LONG')
        ->and(CatalogName::priceTable('Uni')->value)->toBe('Uni')
        ->and(CatalogName::priceTable(str_repeat('a', 100))->value)->toHaveLength(100)
        ->and($code(static fn () => CatalogName::priceTable('Un')))->toBe('CATALOG_NAME_TOO_SHORT')
        ->and($code(static fn () => CatalogName::priceTable(str_repeat('a', 101))))->toBe('CATALOG_NAME_TOO_LONG');
});

test('RN-CAT-002: the code is optional, up to 20 characters, compared without case; the TUSS code only digits, up to 10', function () use ($code): void {
    expect(ProcedureCode::fromInput(null))->toBeNull()
        ->and(ProcedureCode::fromInput("  \t "))->toBeNull()
        ->and(ProcedureCode::fromInput(' RES  01 ')?->value)->toBe('RES 01')
        ->and(ProcedureCode::fromInput('ÁB-c')?->key())->toBe('áb-c')
        ->and(ProcedureCode::fromInput(str_repeat('x', 20))?->value)->toHaveLength(20)
        ->and($code(static fn () => ProcedureCode::fromInput(str_repeat('x', 21))))->toBe('PROCEDURE_CODE_TOO_LONG')
        ->and(TussCode::fromInput(null))->toBeNull()
        ->and(TussCode::fromInput(' '))->toBeNull()
        ->and(TussCode::fromInput(' 0123456789 ')?->value)->toBe('0123456789')
        ->and(TussCode::fromInput('1')?->value)->toBe('1')
        ->and($code(static fn () => TussCode::fromInput('12345678901')))->toBe('TUSS_CODE_INVALID')
        ->and($code(static fn () => TussCode::fromInput('8510019-6')))->toBe('TUSS_CODE_INVALID')
        ->and($code(static fn () => TussCode::fromInput("123\n")))->toBe('none')
        ->and($code(static fn () => TussCode::fromInput('12a')))->toBe('TUSS_CODE_INVALID');
});

test('RN-CAT-017: a group is removed only with no procedure left, at the version seen', function () use ($id, $code): void {
    $group = ProcedureGroup::restore($id('1'), $id('2'), CatalogName::group('Laser'), 3);

    expect($code(static fn () => $group->assertRemovable(3, 1)))->toBe('PROCEDURE_GROUP_NOT_EMPTY')
        ->and($code(static fn () => $group->assertRemovable(2, 0)))->toBe('VERSION_CONFLICT')
        ->and($code(static fn () => $group->assertRemovable(3, 0)))->toBe('none');

    $group->rename(3, CatalogName::group('Laserterapia'));
    expect($group->name()->value)->toBe('Laserterapia')->and($group->clinicId())->toEqual($id('2'));
});

test('RN-CAT-013: the Particular is born active and stays so; an insurance table may be inactivated and removed', function () use ($id, $code): void {
    $particular = PriceTable::particular($id('1'), $id('2'));
    expect($particular->name()->value)->toBe('Particular')->and($particular->isActive())->toBeTrue()->and($particular->isParticular())->toBeTrue()
        ->and($code(static fn () => $particular->change(0, CatalogName::priceTable('Particular'), false)))->toBe('PRICE_TABLE_PROTECTED')
        ->and($code(static fn () => $particular->assertRemovable(0)))->toBe('PRICE_TABLE_PROTECTED')
        ->and($particular->isActive())->toBeTrue();

    $particular->change(0, CatalogName::priceTable('Tabela própria'), true);
    expect($particular->name()->value)->toBe('Tabela própria');

    $insurance = PriceTable::insurance($id('3'), $id('2'), CatalogName::priceTable('Odonto Saúde'));
    expect($insurance->isParticular())->toBeFalse()->and($insurance->isActive())->toBeTrue()
        ->and($code(static fn () => $insurance->change(1, CatalogName::priceTable('Odonto'), false)))->toBe('VERSION_CONFLICT')
        ->and($code(static fn () => $insurance->assertRemovable(1)))->toBe('VERSION_CONFLICT')
        ->and($code(static fn () => $insurance->assertRemovable(0)))->toBe('none');

    $insurance->change(0, CatalogName::priceTable('Odonto'), false);
    expect($insurance->isActive())->toBeFalse()->and($insurance->name()->value)->toBe('Odonto');
});

test('RN-CAT-016: a procedure is changed and removed only at the version seen; removing it records when', function () use ($id, $code): void {
    $procedure = Procedure::restore($id('1'), $id('2'), $id('3'), CatalogName::procedure('Selante'), null, null, true, 2);
    $at = new DateTimeImmutable('2026-12-25 12:00:00Z');

    expect($code(static fn () => $procedure->change(1, $id('4'), CatalogName::procedure('Selante'), null, null, false)))->toBe('VERSION_CONFLICT')
        ->and($code(static fn () => $procedure->remove(1, $at)))->toBe('VERSION_CONFLICT')
        ->and($procedure->removedAt())->toBeNull();

    $procedure->change(2, $id('4'), CatalogName::procedure('Selante resinoso'), ProcedureCode::fromInput('SEL'), TussCode::fromInput('85100099'), false);
    $procedure->remove(2, $at);

    expect($procedure->groupId())->toEqual($id('4'))
        ->and($procedure->name()->value)->toBe('Selante resinoso')
        ->and($procedure->code()?->value)->toBe('SEL')
        ->and($procedure->tuss()?->value)->toBe('85100099')
        ->and($procedure->isActive())->toBeFalse()
        ->and($procedure->removedAt())->toBe($at)
        ->and($procedure->clinicId())->toEqual($id('2'));
});

test('RN-CAT-019: the search text is trimmed, on one line, up to 100 characters', function () use ($id): void {
    expect((new ProcedureFilter("  resina \n composta "))->text)->toBe('resina composta')
        ->and((new ProcedureFilter)->text)->toBe('')
        ->and((new ProcedureFilter(str_repeat('a', 150)))->text)->toHaveLength(100)
        ->and((new ProcedureFilter(null, $id('1'), true))->withInactive)->toBeTrue();
});
