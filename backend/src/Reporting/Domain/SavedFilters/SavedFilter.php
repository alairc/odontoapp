<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Domain\SavedFilters;

use InvalidArgumentException;
use OdontoApp\Reporting\Domain\ReportKey;
use OdontoApp\Shared\Domain\Aggregate\AggregateRoot;
use OdontoApp\Shared\Domain\Document\PageOrientation;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** The filters of a report a user kept under a name, for themselves only (RN-REL-026). */
final class SavedFilter extends AggregateRoot
{
    /** The most a user keeps, of every report together. */
    public const int MAX_PER_USER = 20;

    private function __construct(
        private readonly Uuid $id,
        private readonly Uuid $clinicId,
        private readonly Uuid $userId,
        private FilterName $name,
        private ReportCriteria $criteria,
        private PageOrientation $orientation,
    ) {}

    public static function create(Uuid $id, Uuid $clinicId, Uuid $userId, FilterName $name, ReportCriteria $criteria, PageOrientation $orientation): self
    {
        return new self($id, $clinicId, $userId, $name, $criteria, $orientation);
    }

    public static function restore(Uuid $id, Uuid $clinicId, Uuid $userId, FilterName $name, ReportCriteria $criteria, PageOrientation $orientation, int $version): self
    {
        $filter = new self($id, $clinicId, $userId, $name, $criteria, $orientation);
        $filter->restoreVersion($version);

        return $filter;
    }

    /** Renames and updates it; it stays of the same report. */
    public function change(FilterName $name, ReportCriteria $criteria, PageOrientation $orientation): void
    {
        if ($criteria->report !== $this->report()) {
            throw new InvalidArgumentException('A saved filter does not change report.');
        }

        $this->name = $name;
        $this->criteria = $criteria;
        $this->orientation = $orientation;
    }

    public function id(): Uuid
    {
        return $this->id;
    }

    public function clinicId(): Uuid
    {
        return $this->clinicId;
    }

    public function userId(): Uuid
    {
        return $this->userId;
    }

    public function report(): ReportKey
    {
        return $this->criteria->report;
    }

    public function name(): FilterName
    {
        return $this->name;
    }

    public function criteria(): ReportCriteria
    {
        return $this->criteria;
    }

    public function orientation(): PageOrientation
    {
        return $this->orientation;
    }
}
