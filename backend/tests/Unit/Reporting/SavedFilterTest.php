<?php

declare(strict_types=1);

use OdontoApp\Reporting\Domain\ReportKey;
use OdontoApp\Reporting\Domain\SavedFilters\FilterName;
use OdontoApp\Reporting\Domain\SavedFilters\RelativePeriod;
use OdontoApp\Reporting\Domain\SavedFilters\ReportCriteria;
use OdontoApp\Reporting\Domain\SavedFilters\SavedFilter;
use OdontoApp\Shared\Domain\Document\PageOrientation;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/* The filters a user keeps for a report (RN-REL-026). */

mutates(FilterName::class, RelativePeriod::class, ReportCriteria::class, SavedFilter::class);

test('RN-REL-026: a relative period moves with the day', function (RelativePeriod $period, string $today, string $from, string $to): void {
    expect($period->days(new DateTimeImmutable($today, new DateTimeZone('America/Sao_Paulo'))))->toBe(['from' => $from, 'to' => $to]);
})->with([
    [RelativePeriod::CurrentMonth, '2026-12-28 23:59:59', '2026-12-01', '2026-12-31'],
    [RelativePeriod::CurrentMonth, '2028-02-10', '2028-02-01', '2028-02-29'],
    [RelativePeriod::PreviousMonth, '2026-12-31', '2026-11-01', '2026-11-30'],
    [RelativePeriod::PreviousMonth, '2027-01-31', '2026-12-01', '2026-12-31'],
    [RelativePeriod::Last30Days, '2026-12-28', '2026-11-29', '2026-12-28'],
]);

test('RN-REL-026: the name has 3 to 60 characters on one line, and its key ignores case and accents', function (): void {
    expect((new FilterName("  Mês   de\nJúlia "))->value)->toBe('Mês de Júlia')
        ->and((new FilterName('Mês de Júlia'))->key())->toBe('mes de julia')
        ->and((new FilterName('Mês'))->value)->toBe('Mês')
        ->and((new FilterName(str_repeat('é', 60)))->value)->toBe(str_repeat('é', 60));

    foreach (['', ' ab ', str_repeat('é', 61)] as $wrong) {
        expect(static fn (): FilterName => new FilterName($wrong))->toThrow(DomainException::class, 'Dê um nome de 3 a 60 caracteres.');
    }
});

test('RN-REL-026: the criteria are only the filters the report has, and a relative period takes the place of the dates', function (): void {
    expect(new ReportCriteria(ReportKey::Payments, ['from' => '2026-12-01', 'to' => '2026-12-31', 'responsible' => 'all', 'payment_method' => 'pix'])->values)->toHaveCount(4)
        ->and(new ReportCriteria(ReportKey::Payments, [], RelativePeriod::CurrentMonth)->period)->toBe(RelativePeriod::CurrentMonth)
        ->and(ReportCriteria::hasPeriod(ReportKey::PatientsToReturn))->toBeFalse()
        ->and(ReportCriteria::hasPeriod(ReportKey::Overdue))->toBeTrue()
        ->and(static fn (): ReportCriteria => new ReportCriteria(ReportKey::Payments, ['months' => 6]))->toThrow(InvalidArgumentException::class)
        ->and(static fn (): ReportCriteria => new ReportCriteria(ReportKey::PatientsToReturn, ['months' => 6], RelativePeriod::CurrentMonth))->toThrow(InvalidArgumentException::class)
        ->and(static fn (): ReportCriteria => new ReportCriteria(ReportKey::Payments, ['to' => '2026-12-31'], RelativePeriod::CurrentMonth))->toThrow(InvalidArgumentException::class);
});

test('RN-REL-026: each report has the filters of its own route', function (ReportKey $report, array $fields): void {
    expect(ReportCriteria::fields($report))->toBe($fields);
})->with([
    [ReportKey::Overdue, ['from', 'to', 'responsible', 'price_table_id']],
    [ReportKey::Payments, ['from', 'to', 'responsible', 'payment_method']],
    [ReportKey::Birthdays, ['from', 'to', 'professional_id', 'insurance']],
    [ReportKey::PatientsToReturn, ['months', 'professional_id']],
    [ReportKey::AttendedPatients, ['from', 'to', 'professional_id']],
]);

test('RN-REL-026: a saved filter is renamed and updated, never of another report', function (): void {
    $id = new Uuid('01936a00-0000-7000-8000-0000000000aa');
    $filter = SavedFilter::create($id, $id, $id, new FilterName('Retorno'), new ReportCriteria(ReportKey::PatientsToReturn, ['months' => 6]), PageOrientation::Portrait);
    $filter->change(new FilterName('Retorno longo'), new ReportCriteria(ReportKey::PatientsToReturn, ['months' => 12]), PageOrientation::Landscape);

    expect($filter->name()->value)->toBe('Retorno longo')
        ->and($filter->criteria()->values)->toBe(['months' => 12])
        ->and($filter->orientation())->toBe(PageOrientation::Landscape)
        ->and(static fn () => $filter->change(new FilterName('Outro'), new ReportCriteria(ReportKey::Overdue, []), PageOrientation::Portrait))->toThrow(InvalidArgumentException::class);
});
