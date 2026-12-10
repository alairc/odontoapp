<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Tenancy\Tenant;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Application\Tenancy\TenantNotResolved;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Audit\DatabaseAuditTrail;
use OdontoApp\Shared\Infrastructure\Context\CorrelationId;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;

mutates(DatabaseAuditTrail::class);

beforeEach(function (): void {
    $this->clock = new FrozenClock('2026-03-10 23:30:00.125', 'America/Manaus');
    $this->app->instance(Clock::class, $this->clock);
    $this->clinic = new Uuid('01936a00-0000-7000-8000-00000000000a');
    $this->tenant = app(TenantContext::class);
    $this->tenant->enter(new Tenant($this->clinic, new DateTimeZone('America/Manaus')));
});

afterEach(function (): void {
    $this->tenant->leave();
});

test('ADR-0001: the audit trail records clinic, actor, action, record, metadata, instant and correlation ID', function (): void {
    app(CorrelationId::class)->use('0e5b1f9a-3c1d-4f7e-9a2b-1c2d3e4f5a6b');
    $actor = new Uuid('01936a00-0000-7000-8000-0000000000aa');
    $subject = new Uuid('01936a00-0000-7000-8000-000000000001');

    app(AuditTrail::class)->record(new AuditEntry('testing.record_archived', 'testing.record', $subject, $actor, ['status' => 'ARCHIVED', 'count' => 2]));

    $row = DB::table('shared.audit_log')->first();

    expect((new Uuid($row->id))->createdAt()->format('Y-m-d H:i:s.v'))->toBe('2026-03-11 03:30:00.125')
        ->and($row->clinic_id)->toBe($this->clinic->value)
        ->and($row->actor_id)->toBe($actor->value)
        ->and($row->action)->toBe('testing.record_archived')
        ->and($row->subject_type)->toBe('testing.record')
        ->and($row->subject_id)->toBe($subject->value)
        ->and(json_decode($row->metadata, true))->toBe(['count' => 2, 'status' => 'ARCHIVED'])
        ->and($row->correlation_id)->toBe('0e5b1f9a-3c1d-4f7e-9a2b-1c2d3e4f5a6b')
        ->and(Timestamp::parse($row->occurred_at)->format('Y-m-d H:i:s.v'))->toBe('2026-03-11 03:30:00.125');
});

test('ADR-0001: an entry without actor, record or metadata is stored with nulls and an empty object', function (): void {
    app(AuditTrail::class)->record(new AuditEntry('testing.cleanup_ran', 'testing.record'));

    $row = DB::table('shared.audit_log')->first();

    expect($row->actor_id)->toBeNull()
        ->and($row->subject_id)->toBeNull()
        ->and($row->metadata)->toBe('{}')
        ->and($row->correlation_id)->toBeNull();
});

test('ADR-0001: the audit entry joins the use case\'s transaction and rolls back with it', function (): void {
    expect(fn () => app(TransactionManager::class)->transactional(function (): void {
        app(AuditTrail::class)->record(new AuditEntry('testing.record_archived', 'testing.record'));

        throw new RuntimeException('falhou');
    }))->toThrow(RuntimeException::class);

    expect(DB::table('shared.audit_log')->count())->toBe(0);
});

test('ADR-0004: the audit trail needs a tenant', function (): void {
    $this->tenant->leave();

    expect(fn () => app(AuditTrail::class)->record(new AuditEntry('testing.record_archived', 'testing.record')))
        ->toThrow(TenantNotResolved::class);
});

test('ADR-0001: the application cannot edit or erase the audit trail (append-only)', function (string $sql): void {
    app(AuditTrail::class)->record(new AuditEntry('testing.record_archived', 'testing.record'));

    expect(fn () => DB::statement($sql))->toThrow(QueryException::class, 'permission denied')
        ->and(DB::table('shared.audit_log')->count())->toBe(1);
})->with([
    'update' => ["update shared.audit_log set action = 'testing.forged'"],
    'delete' => ['delete from shared.audit_log'],
    'truncate' => ['truncate shared.audit_log'],
]);

test('ADR-0004: a clinic does not see another clinic\'s audit trail', function (): void {
    app(AuditTrail::class)->record(new AuditEntry('testing.record_archived', 'testing.record'));
    $this->tenant->leave();
    $this->tenant->enter(new Tenant(new Uuid('01936a00-0000-7000-8000-00000000000b'), new DateTimeZone('America/Sao_Paulo')));

    expect(DB::table('shared.audit_log')->count())->toBe(0);
});

test('ADR-0001: metadata that is not valid JSON is refused', function (): void {
    expect(fn () => app(AuditTrail::class)->record(new AuditEntry('testing.record_archived', 'testing.record', null, null, ['note' => "\xB1\x31"])))
        ->toThrow(JsonException::class);
});
