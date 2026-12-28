<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Application\Reports;

use DateTimeImmutable;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\Reporting\Domain\ReportKey;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditReader;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Every report generated goes to the audit: who, which one, its format,
 * filters and number of lines, never a patient's name (RN-REL-025). The entry
 * is a generation, whose id the answer carries. Turning a page sends it back
 * and records nothing, as long as it is the same user's, of today, with the
 * same report and filters; anything else is a new generation, so the id never
 * opens a report without a record.
 */
final readonly class ReportLog
{
    public const string ACTION = 'reporting.report_generated';

    public const string SUBJECT = 'reporting.report';

    /** How far back and how many the user sees again (RN-REL-026). */
    public const int RECENT_DAYS = 30;

    public const int RECENT = 10;

    public function __construct(
        private AuditTrail $audit,
        private AuditReader $entries,
        private Clock $clock,
    ) {}

    /**
     * @param  array<string, string|int|null>  $filters  ids, dates and codes as applied, never a typed text; null: not used
     * @return Uuid the generation the page belongs to
     */
    public function generated(Actor $actor, ReportKey $report, array $filters, int $rows, ReportPage $page): Uuid
    {
        $request = ['report' => $report->value, 'format' => $page->format->value];

        foreach ($filters as $name => $value) {
            if ($value !== null) {
                $request["filter_{$name}"] = $value;
            }
        }

        if ($page->generation !== null && $this->isPageOf($actor, $page->generation, $request)) {
            return $page->generation;
        }

        $id = Uuid::generate($this->clock);
        $this->audit->record(new AuditEntry(self::ACTION, self::SUBJECT, $id, $actor->userId, [...$request, 'rows' => $rows]));

        return $id;
    }

    /**
     * The last different reports the user generated, the newest first: the
     * same filters in another format are the same report (RN-REL-026).
     *
     * @return list<array{report: ReportKey, format: string, rows: int, at: DateTimeImmutable, filters: array<string, string|int>}>
     */
    public function recentOf(Actor $actor): array
    {
        $recent = [];

        foreach ($this->entries->lastDifferent(self::ACTION, $actor->userId, $this->clock->now()->modify('-'.self::RECENT_DAYS.' days'), ['format', 'rows'], self::RECENT) as $entry) {
            $filters = [];

            foreach ($entry['metadata'] as $name => $value) {
                if (str_starts_with($name, 'filter_') && (is_string($value) || is_int($value))) {
                    $filters[substr($name, strlen('filter_'))] = $value;
                }
            }

            $recent[] = [
                'report' => ReportKey::from((string) $entry['metadata']['report']),
                'format' => (string) $entry['metadata']['format'],
                'rows' => (int) $entry['metadata']['rows'],
                'at' => $entry['occurred_at'],
                'filters' => $filters,
            ];
        }

        return $recent;
    }

    /**
     * @param  array<string, string|int>  $request
     */
    private function isPageOf(Actor $actor, Uuid $generation, array $request): bool
    {
        $recorded = $this->entries->metadataOf(self::ACTION, $generation, $actor->userId, $this->clock->today()->setTime(0, 0));

        if ($recorded === null) {
            return false;
        }

        unset($recorded['rows']);
        ksort($recorded);
        ksort($request);

        return $recorded === $request;
    }
}
