<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Application\SavedFilters;

use OdontoApp\Catalog\Contracts\PriceTables;
use OdontoApp\IdentityAccess\Contracts\Members\ClinicProfessionals;
use OdontoApp\Reporting\Application\Patients\ReportBirthdays;
use OdontoApp\Reporting\Application\Reports\ReportInput;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Leaves out of the filters the professional who no longer attends and the
 * price table that is gone, saying which, so that the report opens without
 * them and the screen warns (RN-REL-026). An inactive table still filters.
 */
final readonly class LivingCriteria
{
    private const array PROFESSIONALS = ['responsible', 'professional_id'];

    private const array TABLES = ['price_table_id', 'insurance'];

    public function __construct(
        private ClinicProfessionals $professionals,
        private PriceTables $tables,
    ) {}

    /**
     * @param  array<string, string|int>  $values
     * @return array{filters: array<string, string|int>, dropped: list<string>}
     */
    public function of(array $values): array
    {
        $dropped = [];

        foreach ($values as $field => $value) {
            if (($value !== ReportInput::WHOLE_CLINIC && in_array($field, self::PROFESSIONALS, true) && ! $this->professionals->isActiveProfessional(new Uuid((string) $value)))
                || ($value !== ReportBirthdays::PARTICULAR && in_array($field, self::TABLES, true) && $this->tables->table(new Uuid((string) $value)) === null)) {
                unset($values[$field]);
                $dropped[] = $field;
            }
        }

        return ['filters' => $values, 'dropped' => $dropped];
    }
}
