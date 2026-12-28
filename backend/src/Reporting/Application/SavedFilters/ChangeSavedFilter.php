<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Application\SavedFilters;

use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\Reporting\Domain\SavedFilters\SavedFilterRepository;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Renames and updates a filter of the user's own (RN-REL-026).
 *
 * @phpstan-import-type SavedFilterData from SavedFilterView
 */
#[NoPermissionRequired(reason: 'Each user changes only their own filters; another user\'s is not found.')]
final readonly class ChangeSavedFilter
{
    public function __construct(
        private SavedFilterRepository $filters,
        private SavedFilterRules $rules,
        private SavedFilterView $view,
        private TransactionManager $transactions,
    ) {}

    /**
     * @return SavedFilterData
     *
     * @throws DomainException SAVED_FILTER_NOT_FOUND, VERSION_CONFLICT or VALIDATION_FAILED with every broken field
     */
    public function handle(Actor $actor, Uuid $filterId, SavedFilterInput $input): array
    {
        return $this->transactions->transactional(function () use ($actor, $filterId, $input): array {
            $filter = $this->filters->get($filterId, $actor->userId);
            $fields = $this->rules->validate($filter->report(), $actor->userId, $filterId, $input);
            $filter->change($fields->name, $fields->criteria, $fields->orientation);
            $this->filters->save($filter);

            return $this->view->of($filter);
        });
    }
}
