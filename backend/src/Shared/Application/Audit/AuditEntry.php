<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Application\Audit;

use InvalidArgumentException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * One line of the account's audit trail: who did what to which record.
 *
 * The metadata says what changed in technical terms (field names, statuses,
 * IDs); it never carries clinical content or personal data (S-10, LGPD).
 */
final readonly class AuditEntry
{
    /** "<module>.<action>", e.g. "patients.patient_anonymized". */
    private const string ACTION = '/^[a-z][a-z_]*\.[a-z][a-z0-9_]*$/D';

    /** "<module>.<record>", e.g. "patients.patient". */
    private const string SUBJECT = '/^[a-z][a-z_]*\.[a-z][a-z0-9_]*$/D';

    /**
     * @param  array<string, scalar|null>  $metadata
     */
    public function __construct(
        public string $action,
        public string $subjectType,
        public ?Uuid $subjectId = null,
        public ?Uuid $actorId = null,
        public array $metadata = [],
    ) {
        if (preg_match(self::ACTION, $action) !== 1) {
            throw new InvalidArgumentException("Audit action must look like 'module.action', got '{$action}'.");
        }

        if (preg_match(self::SUBJECT, $subjectType) !== 1) {
            throw new InvalidArgumentException("Audit subject must look like 'module.record', got '{$subjectType}'.");
        }

        foreach ($metadata as $key => $value) {
            if (! is_string($key) || ! (is_scalar($value) || $value === null)) {
                throw new InvalidArgumentException('Audit metadata is a flat map of names to scalar values.');
            }
        }
    }
}
