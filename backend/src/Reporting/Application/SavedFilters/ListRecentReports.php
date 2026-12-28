<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Application\SavedFilters;

use DateTimeImmutable;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\Reporting\Application\Reports\ReportInput;
use OdontoApp\Reporting\Application\Reports\ReportLog;
use OdontoApp\Reporting\Domain\ReportKey;
use OdontoApp\Reporting\Domain\SavedFilters\ReportCriteria;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;

/**
 * The last 10 different reports the user generated in the last 30 days, read
 * from the audit (RN-REL-025, RN-REL-026): each with the filters its route
 * takes to generate it again, asking the permission of now.
 *
 * @phpstan-type RecentReportData array{report: string, format: string, rows: int, generated_at: DateTimeImmutable, filters: array<string, string|int>, dropped: list<string>}
 */
#[NoPermissionRequired(reason: 'Each user sees only what they generated; generating again asks the permission of the report.')]
final readonly class ListRecentReports
{
    public function __construct(
        private ReportLog $log,
        private LivingCriteria $living,
    ) {}

    /**
     * @return list<RecentReportData>
     */
    public function handle(Actor $actor): array
    {
        return array_map(fn (array $generated): array => [
            'report' => $generated['report']->value,
            'format' => $generated['format'],
            'rows' => $generated['rows'],
            'generated_at' => $generated['at'],
            ...$this->living->of(self::filters($generated['report'], $generated['filters'])),
        ], $this->log->recentOf($actor));
    }

    /**
     * The audit names the responsible by id, and none is the whole clinic; the
     * route, without one, would start on the user's own (RN-REL-003).
     *
     * @param  array<string, string|int>  $recorded
     * @return array<string, string|int>
     */
    private static function filters(ReportKey $report, array $recorded): array
    {
        if (in_array('responsible', ReportCriteria::fields($report), true)) {
            $recorded['responsible'] = $recorded['responsible_id'] ?? ReportInput::WHOLE_CLINIC;
            unset($recorded['responsible_id']);
        }

        return $recorded;
    }
}
