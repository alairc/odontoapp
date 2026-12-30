<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Domain\SavedFilters;

use InvalidArgumentException;
use OdontoApp\Reporting\Domain\ReportKey;

/**
 * What a report is asked with (RN-REL-026), by the names its route takes: only
 * the filters it has, and a period either fixed, in "from" and "to", or
 * relative.
 */
final readonly class ReportCriteria
{
    private const array PERIOD = ['from', 'to'];

    /**
     * @param  array<string, string|int>  $values
     *
     * @throws InvalidArgumentException for a filter the report does not have
     */
    public function __construct(
        public ReportKey $report,
        public array $values,
        public ?RelativePeriod $period = null,
    ) {
        $allowed = self::fields($report);

        foreach (array_keys($values) as $field) {
            if (! in_array($field, $allowed, true)) {
                throw new InvalidArgumentException("The report {$report->value} has no filter {$field}.");
            }
        }

        if ($period !== null && (! self::hasPeriod($report) || array_intersect(self::PERIOD, array_keys($values)) !== [])) {
            throw new InvalidArgumentException('A relative period takes the place of the dates of a report that has them.');
        }
    }

    /**
     * @return list<string>
     */
    public static function fields(ReportKey $report): array
    {
        return match ($report) {
            ReportKey::Overdue => [...self::PERIOD, 'responsible', 'price_table_id'],
            ReportKey::Payments => [...self::PERIOD, 'responsible', 'payment_method'],
            ReportKey::Birthdays => [...self::PERIOD, 'professional_id', 'insurance'],
            ReportKey::PatientsToReturn => ['months', 'professional_id'],
            ReportKey::AttendedPatients => [...self::PERIOD, 'professional_id'],
        };
    }

    public static function hasPeriod(ReportKey $report): bool
    {
        return in_array('from', self::fields($report), true);
    }
}
