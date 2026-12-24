<?php

declare(strict_types=1);

namespace OdontoApp\Patients\Application\ListPatients;

use OdontoApp\Patients\Application\Port\PatientDirectory;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The patients of the clinic, 25 a page (RN-GER-007), the most recent first
 * (RN-PAC-022), optionally searched by name, CPF, mobile or e-mail (RN-PAC-020).
 */
#[NoPermissionRequired(reason: 'Every member of the clinic sees its patients: the catalog has no key to read them (PRD-001 §2.3, T-144).')]
final readonly class ListPatients
{
    public const int PER_PAGE = 25;

    public function __construct(
        private PatientDirectory $directory,
        private Clock $clock,
    ) {}

    /**
     * @throws DomainException CURSOR_INVALID
     */
    public function handle(string $term, ?string $cursor): PatientPage
    {
        $after = $cursor === null ? null : PatientCursor::decode($cursor);
        $found = $this->directory->find(new SearchTerm($term), $after, self::PER_PAGE + 1, $this->clock->today());

        if (count($found) <= self::PER_PAGE) {
            return new PatientPage($found, null);
        }

        $page = array_slice($found, 0, self::PER_PAGE);
        $last = $page[self::PER_PAGE - 1];

        return new PatientPage($page, new PatientCursor($last->registeredAt, new Uuid($last->patientId)));
    }
}
