<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Application\SavedFilters;

use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\Reporting\Domain\SavedFilters\SavedFilterRepository;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** Removes a filter of the user's own (RN-REL-026). */
#[NoPermissionRequired(reason: 'Each user removes only their own filters; another user\'s is not found.')]
final readonly class RemoveSavedFilter
{
    public function __construct(private SavedFilterRepository $filters) {}

    /**
     * @throws DomainException SAVED_FILTER_NOT_FOUND
     */
    public function handle(Actor $actor, Uuid $filterId): void
    {
        $this->filters->remove($this->filters->get($filterId, $actor->userId));
    }
}
