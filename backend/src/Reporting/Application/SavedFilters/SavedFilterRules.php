<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Application\SavedFilters;

use OdontoApp\Reporting\Application\Patients\ReportBirthdays;
use OdontoApp\Reporting\Application\Reports\ReportInput;
use OdontoApp\Reporting\Domain\ReportKey;
use OdontoApp\Reporting\Domain\SavedFilters\FilterName;
use OdontoApp\Reporting\Domain\SavedFilters\RelativePeriod;
use OdontoApp\Reporting\Domain\SavedFilters\ReportCriteria;
use OdontoApp\Reporting\Domain\SavedFilters\SavedFilterRepository;
use OdontoApp\Shared\Domain\Document\PageOrientation;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * What saving and changing a filter check, all at once: the name, unique for
 * the user in the report, and the filters by the rules of the report itself,
 * so that a saved filter always opens it (RN-REL-026).
 */
final readonly class SavedFilterRules
{
    public function __construct(private SavedFilterRepository $filters) {}

    /**
     * @throws DomainException VALIDATION_FAILED with every broken field
     */
    public function validate(ReportKey $report, Uuid $userId, ?Uuid $except, SavedFilterInput $input): SavedFilterFields
    {
        $check = new ReportInput;
        $name = $check->collect('name', static fn (): FilterName => new FilterName($input->name ?? ''));

        if ($name !== null && $this->filters->nameTaken($userId, $report, $name->key(), $except)) {
            $check->add('SAVED_FILTER_DUPLICATED', 'Você já tem um filtro com este nome neste relatório.', 'name');
        }

        $orientation = $input->orientation === null ? PageOrientation::Portrait : PageOrientation::tryFrom($input->orientation);

        if ($orientation === null) {
            $check->add('ORIENTATION_INVALID', 'Escolha retrato ou paisagem.', 'orientation');
        }

        foreach (array_diff(array_keys($input->values), ReportCriteria::fields($report)) as $field) {
            $check->add('FILTER_NOT_OF_REPORT', 'Este relatório não tem este filtro.', $field);
        }

        $period = $this->period($check, $report, $input);
        $this->check($check, $report, $input->values);
        $check->throwIfAny();

        /** @var FilterName $name */
        /** @var PageOrientation $orientation */
        return new SavedFilterFields($name, new ReportCriteria($report, $input->values, $period), $orientation);
    }

    private function period(ReportInput $check, ReportKey $report, SavedFilterInput $input): ?RelativePeriod
    {
        $from = self::text($input->values, 'from');
        $to = self::text($input->values, 'to');

        if ($input->period !== null) {
            $period = RelativePeriod::tryFrom($input->period);

            if ($period === null || ! ReportCriteria::hasPeriod($report)) {
                $check->add('RELATIVE_PERIOD_INVALID', 'Escolha um período da lista.', 'period');
            }

            if ($from !== null || $to !== null) {
                $check->add('PERIOD_AMBIGUOUS', 'Escolha as datas ou um período, não os dois.', 'period');
            }

            return $period;
        }

        match ($report) {
            ReportKey::Overdue => $check->period($from, $to, false),
            ReportKey::Payments => $check->period($from, $to, true),
            ReportKey::Birthdays, ReportKey::AttendedPatients => $check->yearPeriod($from, $to),
            ReportKey::PatientsToReturn => null,
        };

        return null;
    }

    /**
     * @param  array<string, string|int>  $values
     */
    private function check(ReportInput $check, ReportKey $report, array $values): void
    {
        $responsible = self::text($values, 'responsible');
        $insurance = self::text($values, 'insurance');

        $check->id($responsible === ReportInput::WHOLE_CLINIC ? null : $responsible, 'responsible');
        $check->id($insurance === ReportBirthdays::PARTICULAR ? null : $insurance, 'insurance');
        $check->id(self::text($values, 'price_table_id'), 'price_table_id');
        $check->id(self::text($values, 'professional_id'), 'professional_id');
        $check->paymentMethod(self::text($values, 'payment_method'));

        if ($report === ReportKey::PatientsToReturn) {
            $check->returnMonths(isset($values['months']) ? (int) $values['months'] : null);
        }
    }

    /**
     * @param  array<string, string|int>  $values
     */
    private static function text(array $values, string $field): ?string
    {
        return isset($values[$field]) ? (string) $values[$field] : null;
    }
}
