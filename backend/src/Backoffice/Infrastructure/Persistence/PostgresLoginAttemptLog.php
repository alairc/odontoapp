<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Infrastructure\Persistence;

use DateTimeImmutable;
use OdontoApp\Backoffice\Application\Port\LoginAttemptLog;
use OdontoApp\Backoffice\Application\Port\LoginOutcome;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;

/** backoffice.login_attempts, append only (RN-BKO-006). */
final readonly class PostgresLoginAttemptLog implements LoginAttemptLog
{
    public const string TABLE = 'backoffice.login_attempts';

    public function __construct(
        private BackofficeConnection $connection,
        private Clock $clock,
    ) {}

    public function record(string $email, ?Uuid $operatorId, string $ip, LoginOutcome $outcome, DateTimeImmutable $at): void
    {
        $this->connection->get()->table(self::TABLE)->insert([
            'attempt_id' => Uuid::generate($this->clock)->value,
            'email' => mb_substr($email, 0, 254),
            'operator_id' => $operatorId?->value,
            'ip' => $ip,
            'outcome' => $outcome->value,
            'attempted_at' => Timestamp::of($at),
        ]);
    }
}
