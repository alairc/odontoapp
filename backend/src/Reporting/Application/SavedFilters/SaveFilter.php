<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Application\SavedFilters;

use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\Reporting\Domain\ReportKey;
use OdontoApp\Reporting\Domain\SavedFilters\SavedFilter;
use OdontoApp\Reporting\Domain\SavedFilters\SavedFilterRepository;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Keeps the filters of a report under a name, up to 20 per user (RN-REL-026).
 * Not audited: it opens nothing, and the report it opens is.
 *
 * @phpstan-import-type SavedFilterData from SavedFilterView
 */
#[NoPermissionRequired(reason: 'Each user keeps only their own filters; opening one asks the permission of its report.')]
final readonly class SaveFilter
{
    public function __construct(
        private SavedFilterRepository $filters,
        private SavedFilterRules $rules,
        private SavedFilterView $view,
        private TransactionManager $transactions,
        private Clock $clock,
    ) {}

    /**
     * @return SavedFilterData
     *
     * @throws DomainException VALIDATION_FAILED with every broken field, or SAVED_FILTERS_TOO_MANY
     */
    public function handle(Actor $actor, ?string $report, SavedFilterInput $input): array
    {
        $key = ReportKey::tryFrom($report ?? '') ?? throw DomainException::businessRule(
            'VALIDATION_FAILED',
            'Há dados inválidos. Corrija os campos indicados.',
            new Violation('REPORT_INVALID', 'Escolha um relatório da lista.', 'report'),
        );

        return $this->transactions->transactional(function () use ($actor, $key, $input): array {
            $fields = $this->rules->validate($key, $actor->userId, null, $input);

            if ($this->filters->lockedCount($actor->userId) >= SavedFilter::MAX_PER_USER) {
                throw DomainException::businessRule('SAVED_FILTERS_TOO_MANY', 'Você já tem 20 filtros salvos. Exclua um para salvar outro.');
            }

            $filter = SavedFilter::create(Uuid::generate($this->clock), $actor->clinicId, $actor->userId, $fields->name, $fields->criteria, $fields->orientation);
            $this->filters->save($filter);

            return $this->view->of($filter);
        });
    }
}
