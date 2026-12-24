<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Application\WorkingHours;

use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\Scheduling\Domain\ValueObject\WorkingHours;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * @phpstan-import-type WorkingHoursInput from WorkingHours
 */
final readonly class ChangeWorkingHoursCommand
{
    /**
     * @param  WorkingHoursInput  $workingHours
     */
    public function __construct(
        public Actor $actor,
        public Uuid $professionalId,
        public ?string $effectiveFrom,
        public array $workingHours,
    ) {}
}
