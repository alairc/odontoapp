<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Domain;

use DateTimeImmutable;
use InvalidArgumentException;
use OdontoApp\Scheduling\Domain\ValueObject\CalendarDate;
use OdontoApp\Scheduling\Domain\ValueObject\GridVersion;
use OdontoApp\Scheduling\Domain\ValueObject\WorkingHours;
use OdontoApp\Shared\Domain\Aggregate\AggregateRoot;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The agenda of one professional (RN-AGE-001) and the versions of its grid.
 *
 * A change of the grid starts on a chosen day, today or later, and never
 * touches the past (RN-AGE-007, RN-AGE-021): it replaces the versions that would
 * start on that day or after it, and the earlier ones keep ruling their days.
 * Before any change, the agenda follows the default grid (RN-AGE-002).
 */
final class Agenda extends AggregateRoot
{
    /**
     * @param  list<GridVersion>  $versions  by start day, oldest first
     */
    private function __construct(
        private readonly Uuid $id,
        private readonly Uuid $clinicId,
        private readonly Uuid $professionalId,
        private array $versions,
        private DateTimeImmutable $updatedAt,
    ) {}

    public static function open(Uuid $id, Uuid $clinicId, Uuid $professionalId, DateTimeImmutable $openedAt): self
    {
        return new self($id, $clinicId, $professionalId, [], $openedAt);
    }

    /**
     * Rebuilds a stored agenda (repository only).
     *
     * @param  list<GridVersion>  $versions
     */
    public static function restore(Uuid $id, Uuid $clinicId, Uuid $professionalId, array $versions, DateTimeImmutable $updatedAt, int $version): self
    {
        usort($versions, static fn (GridVersion $a, GridVersion $b): int => $a->effectiveFrom->value <=> $b->effectiveFrom->value);

        foreach ($versions as $index => $gridVersion) {
            if ($index > 0 && $gridVersion->effectiveFrom->equals($versions[$index - 1]->effectiveFrom)) {
                throw new InvalidArgumentException('Two versions of a grid never start on the same day.');
            }
        }

        $agenda = new self($id, $clinicId, $professionalId, $versions, $updatedAt);
        $agenda->restoreVersion($version);

        return $agenda;
    }

    /**
     * @throws DomainException VALIDATION_FAILED (EFFECTIVE_FROM_IN_PAST) when the change would start before today
     */
    public function changeWorkingHours(WorkingHours $workingHours, CalendarDate $effectiveFrom, CalendarDate $today, DateTimeImmutable $changedAt): void
    {
        $violation = self::effectiveFromViolation($effectiveFrom, $today);

        if ($violation !== null) {
            throw DomainException::businessRule(Violations::DEFAULT_CODE, Violations::DEFAULT_MESSAGE, $violation);
        }

        $kept = array_values(array_filter(
            $this->versions,
            static fn (GridVersion $version): bool => $version->effectiveFrom->isBefore($effectiveFrom),
        ));

        $this->versions = [...$kept, new GridVersion($effectiveFrom, $workingHours)];
        $this->updatedAt = $changedAt;
    }

    /** A change of the grid never starts before today (RN-AGE-021): the violation, or null when the day is fine. */
    public static function effectiveFromViolation(CalendarDate $effectiveFrom, CalendarDate $today): ?Violation
    {
        return $effectiveFrom->isBefore($today)
            ? new Violation('EFFECTIVE_FROM_IN_PAST', 'A nova grade vale a partir de hoje ou de uma data futura.', 'effective_from')
            : null;
    }

    /** The grid that rules the given day: the latest version started on it or before, or the default grid. */
    public function workingHoursOn(CalendarDate $day): WorkingHours
    {
        return $this->versionOn($day)->workingHours ?? WorkingHours::defaults();
    }

    /** The version in force on the day, or null when the default grid rules it. */
    public function versionOn(CalendarDate $day): ?GridVersion
    {
        $found = null;

        foreach ($this->versions as $version) {
            if ($day->isBefore($version->effectiveFrom)) {
                break;
            }

            $found = $version;
        }

        return $found;
    }

    /**
     * The versions that start after the given day, oldest first.
     *
     * @return list<GridVersion>
     */
    public function versionsAfter(CalendarDate $day): array
    {
        return array_values(array_filter(
            $this->versions,
            static fn (GridVersion $version): bool => $day->isBefore($version->effectiveFrom),
        ));
    }

    /**
     * @return list<GridVersion>
     */
    public function versions(): array
    {
        return $this->versions;
    }

    public function id(): Uuid
    {
        return $this->id;
    }

    public function clinicId(): Uuid
    {
        return $this->clinicId;
    }

    public function professionalId(): Uuid
    {
        return $this->professionalId;
    }

    public function updatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
