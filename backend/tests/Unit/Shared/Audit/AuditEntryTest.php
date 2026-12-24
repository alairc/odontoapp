<?php

declare(strict_types=1);

use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

mutates(AuditEntry::class);

test('ADR-0001: an audit entry names the action and the record as module.name', function (): void {
    $subject = new Uuid('01936a00-0000-7000-8000-000000000001');
    $entry = new AuditEntry('patients.patient_anonymized', 'patients.patient', $subject, null, ['reason_code' => 'LEGAL_TERM', 'records' => 3, 'forced' => false, 'note' => null]);

    expect($entry->action)->toBe('patients.patient_anonymized')
        ->and($entry->subjectType)->toBe('patients.patient')
        ->and($entry->subjectId)->toBe($subject)
        ->and($entry->actorId)->toBeNull()
        ->and($entry->metadata)->toBe(['reason_code' => 'LEGAL_TERM', 'records' => 3, 'forced' => false, 'note' => null]);
});

test('ADR-0001: a malformed audit action or subject is a programming error', function (string $action, string $subject, string $message): void {
    expect(fn () => new AuditEntry($action, $subject))->toThrow(InvalidArgumentException::class, $message);
})->with([
    'action without module' => ['anonymized', 'patients.patient', 'Audit action'],
    'action in upper case' => ['Patients.Anonymized', 'patients.patient', 'Audit action'],
    'action with text before' => ['x patients.anonymized', 'patients.patient', 'Audit action'],
    'action with trailing newline' => ["patients.anonymized\n", 'patients.patient', 'Audit action'],
    'subject without module' => ['patients.anonymized', 'patient', 'Audit subject'],
    'subject with three parts' => ['patients.anonymized', 'patients.patient.cpf', 'Audit subject'],
]);

test('S-10: audit metadata is a flat map of scalars (no nested personal records)', function (array $metadata): void {
    expect(fn () => new AuditEntry('patients.patient_viewed', 'patients.patient', null, null, $metadata))
        ->toThrow(InvalidArgumentException::class, 'flat map');
})->with([
    'nested array' => [['patient' => ['name' => 'Maria Fictícia']]],
    'object' => [['at' => new DateTimeImmutable('2026-01-01')]],
    'list instead of map' => [['LEGAL_TERM']],
]);
