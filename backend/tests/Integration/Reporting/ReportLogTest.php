<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\Reporting\Application\Reports\ReportLog;
use OdontoApp\Reporting\Application\Reports\ReportPage;
use OdontoApp\Reporting\Domain\ReportKey;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Audit\DatabaseAuditReader;
use Tests\Support\Tenancy\InTenant;

/* The generations of the reports in the audit (RN-REL-025, R-3), in São Paulo. */

mutates(ReportLog::class, DatabaseAuditReader::class);

beforeEach(function (): void {
    $this->clock = new FrozenClock('2026-12-27 10:00:00', 'America/Sao_Paulo');
    $this->app->instance(Clock::class, $this->clock);
    $this->clinic = Uuid::generate($this->clock);
    $this->maria = new Actor(Uuid::generate($this->clock), $this->clinic, true, true);
    $this->rui = new Actor(Uuid::generate($this->clock), $this->clinic, true, false);
    $this->filters = ['responsible_id' => $this->maria->userId->value, 'months' => 6, 'price_table_id' => null];
    $this->log = fn (?Uuid $generation = null, ?array $filters = null, ReportKey $report = ReportKey::Overdue, ?Actor $actor = null, int $rows = 60, ?Uuid $clinic = null): Uuid => InTenant::run(
        $clinic ?? $this->clinic,
        fn (): Uuid => app(ReportLog::class)->generated($actor ?? $this->maria, $report, $filters ?? $this->filters, $rows, new ReportPage(1, $generation)),
    );
    $this->entries = fn (): array => InTenant::run($this->clinic, static fn (): array => DB::table('shared.audit_log')->orderBy('id')->get()->all());
});

test('RN-REL-025: a report generated records who, which one, format, filters used and lines', function (): void {
    $id = ($this->log)();
    $entries = ($this->entries)();

    expect($entries)->toHaveCount(1)
        ->and($entries[0]->action)->toBe('reporting.report_generated')
        ->and($entries[0]->subject_type)->toBe('reporting.report')
        ->and($entries[0]->subject_id)->toBe($id->value)
        ->and($entries[0]->actor_id)->toBe($this->maria->userId->value)
        ->and(json_decode($entries[0]->metadata, true))->toEqualCanonicalizing([
            'report' => 'overdue', 'format' => 'screen', 'rows' => 60, 'filter_responsible_id' => $this->maria->userId->value, 'filter_months' => 6,
        ]);
});

test('RN-REL-025: turning a page records nothing, even when the number of lines changed meanwhile', function (): void {
    $id = ($this->log)();
    $this->clock->setTo('2026-12-27 23:59:59');

    expect(($this->log)($id, null, ReportKey::Overdue, null, 59)->equals($id))->toBeTrue()
        ->and(($this->entries)())->toHaveCount(1);
});

test('RN-REL-025: generating again records again', function (): void {
    $id = ($this->log)();

    expect(($this->log)()->equals($id))->toBeFalse()
        ->and(($this->entries)())->toHaveCount(2);
});

test('RN-REL-025: a generation of another day, user, report, filters or clinic, or made up, is a new one', function (): void {
    $id = ($this->log)();

    foreach ([
        ($this->log)($id, ['responsible_id' => null, 'months' => 6]),
        ($this->log)($id, [...$this->filters, 'months' => 7]),
        ($this->log)($id, null, ReportKey::Payments),
        ($this->log)($id, null, ReportKey::Overdue, $this->rui),
        ($this->log)(Uuid::generate($this->clock)),
        ($this->log)($id, null, ReportKey::Overdue, null, 60, Uuid::generate($this->clock)),
    ] as $new) {
        expect($new->equals($id))->toBeFalse();
    }

    expect(($this->entries)())->toHaveCount(6);
    $this->clock->setTo('2026-12-28 00:00:00');
    expect(($this->log)($id)->equals($id))->toBeFalse();
});

test('RN-REL-025: the generation lives from the first to the last instant of the day in the clinic', function (): void {
    $this->clock->setTo('2026-12-26 23:59:59');
    $yesterday = ($this->log)();
    $this->clock->setTo('2026-12-27 00:00:00');
    $today = ($this->log)();
    $this->clock->setTo('2026-12-27 23:59:59');

    expect(($this->log)($yesterday)->equals($yesterday))->toBeFalse()
        ->and(($this->log)($today)->equals($today))->toBeTrue();
});
