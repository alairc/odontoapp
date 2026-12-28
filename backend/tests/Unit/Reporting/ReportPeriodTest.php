<?php

declare(strict_types=1);

use OdontoApp\Reporting\Application\Patients\ReportPage;
use OdontoApp\Reporting\Domain\CalendarMonths;
use OdontoApp\Reporting\Domain\ReportPeriod;
use OdontoApp\Shared\Domain\Error\DomainException;
use Tests\Support\IdentityAccess\Violated;

/* The period and the pages of the reports of patients (RN-REL-010, RN-REL-021 to RN-REL-023). */

mutates(ReportPeriod::class, CalendarMonths::class, ReportPage::class);

function reportPeriod(string $from, string $to): ReportPeriod
{
    return ReportPeriod::fromInput($from, $to, new DateTimeZone('America/Sao_Paulo'));
}

test('RN-REL-021: the period runs from midnight to midnight in the clinic, one day or across the year', function (): void {
    $period = reportPeriod('2026-12-20', '2027-01-10');

    expect($period->from->format(DATE_ATOM))->toBe('2026-12-20T00:00:00-03:00')
        ->and($period->to->format(DATE_ATOM))->toBe('2027-01-10T00:00:00-03:00')
        ->and([$period->firstDay(), $period->lastDay()])->toBe(['2026-12-20', '2027-01-10'])
        ->and(reportPeriod('2026-12-20', '2026-12-20')->lastDay())->toBe('2026-12-20');
});

test('RN-REL-023: the period goes up to 12 months', function (string $from, string $last, string $tooLate): void {
    expect(reportPeriod($from, $last)->lastDay())->toBe($last)
        ->and(Violated::fields(static fn () => reportPeriod($from, $tooLate)))->toBe(['to' => ['PERIOD_TOO_LONG']]);
})->with([
    'a calendar year' => ['2026-01-01', '2026-12-31', '2027-01-01'],
    'from the middle' => ['2026-03-15', '2027-03-14', '2027-03-15'],
    'from a 29 February' => ['2028-02-29', '2029-02-27', '2029-02-28'],
]);

test('RN-REL-023: a broken date, both of them, or the end before the start is refused', function (): void {
    expect(Violated::fields(static fn () => reportPeriod('2026-02-30', '')))->toBe(['from' => ['DATE_INVALID'], 'to' => ['DATE_INVALID']])
        ->and(Violated::fields(static fn () => reportPeriod('2026-12-20', '20/12/2026')))->toBe(['to' => ['DATE_INVALID']])
        ->and(Violated::fields(static fn () => reportPeriod('2026-12-20', '2026-12-19')))->toBe(['to' => ['PERIOD_INVALID']]);
});

test('RN-REL-010: a page has 50 lines and says how many there are', function (): void {
    $lines = range(1, 101);

    expect((new ReportPage(1))->of($lines))->toBe(range(1, 50))
        ->and((new ReportPage(3))->of($lines))->toBe([101])
        ->and((new ReportPage(4))->of($lines))->toBe([])
        ->and((new ReportPage(2))->offset)->toBe(50)
        ->and((new ReportPage(2))->meta(100))->toBe(['page' => 2, 'per_page' => 50, 'pages' => 2])
        ->and((new ReportPage(1))->meta(101)['pages'])->toBe(3)
        ->and((new ReportPage(1))->meta(0)['pages'])->toBe(0)
        ->and(static fn () => new ReportPage(0))->toThrow(DomainException::class, 'Página inválida.');
});
