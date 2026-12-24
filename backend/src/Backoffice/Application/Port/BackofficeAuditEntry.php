<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Port;

use DateTimeImmutable;
use InvalidArgumentException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * One line of the backoffice audit (RN-BKO-010): who (an operator, or a command
 * run on the server), from which IP, what, on which account, why and when.
 */
final readonly class BackofficeAuditEntry
{
    /**
     * @param  string  $action  "backoffice.<event>", e.g. backoffice.operator_created
     * @param  Uuid|null  $operatorId  the operator who acted, or the one affected by a command
     * @param  'operator'|'command'  $actor
     * @param  array<string, scalar|null>  $metadata  never a secret
     */
    public function __construct(
        public string $action,
        public string $actor,
        public ?Uuid $operatorId,
        public ?string $ip,
        public DateTimeImmutable $occurredAt,
        public ?Uuid $clinicId = null,
        public ?string $reason = null,
        public array $metadata = [],
    ) {
        if (preg_match('/^backoffice\.[a-z][a-z0-9_]*$/D', $action) !== 1) {
            throw new InvalidArgumentException("Audit action must be backoffice.<snake_case>, got {$action}.");
        }

        if (! in_array($actor, ['operator', 'command'], true)) {
            throw new InvalidArgumentException("Audit actor must be operator or command, got {$actor}.");
        }
    }
}
