<?php

declare(strict_types=1);

namespace OdontoApp\Patients\Application\ListPatients;

use OdontoApp\Patients\Application\Port\PatientDirectory;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Domain\Time\Clock;

/**
 * The patient autocomplete (RN-PAC-021): from 3 characters, at most 10
 * patients, shown as "Name — masked CPF". The same search as the list
 * (RN-PAC-020), used by the global search too (RN-PAC-026).
 */
#[NoPermissionRequired(reason: 'Every member of the clinic sees its patients: the catalog has no key to read them (PRD-001 §2.3, T-144).')]
final readonly class AutocompletePatients
{
    public const int MIN_LENGTH = 3;

    public const int LIMIT = 10;

    public function __construct(
        private PatientDirectory $directory,
        private Clock $clock,
    ) {}

    /**
     * @return list<PatientSummary>
     */
    public function handle(string $term): array
    {
        $search = new SearchTerm($term);

        if ($search->length() < self::MIN_LENGTH) {
            return [];
        }

        return $this->directory->find($search, null, self::LIMIT, $this->clock->today());
    }
}
