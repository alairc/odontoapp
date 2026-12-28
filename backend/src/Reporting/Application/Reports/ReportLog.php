<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Application\Reports;

use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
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

    public const string SCREEN = 'screen';

    public function __construct(
        private AuditTrail $audit,
        private AuditReader $entries,
        private Clock $clock,
    ) {}

    /**
     * @param  array<string, string|int|null>  $filters  ids, dates and codes as applied, never a typed text; null: not used
     * @return Uuid the generation the page belongs to
     */
    public function screen(Actor $actor, ReportKey $report, array $filters, int $rows, ?Uuid $generation): Uuid
    {
        $request = ['report' => $report->value, 'format' => self::SCREEN];

        foreach ($filters as $name => $value) {
            if ($value !== null) {
                $request["filter_{$name}"] = $value;
            }
        }

        if ($generation !== null && $this->isPageOf($actor, $generation, $request)) {
            return $generation;
        }

        $id = Uuid::generate($this->clock);
        $this->audit->record(new AuditEntry(self::ACTION, self::SUBJECT, $id, $actor->userId, [...$request, 'rows' => $rows]));

        return $id;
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
