<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Infrastructure\Tenant;

use DateTimeZone;
use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseManager;
use LogicException;
use OdontoApp\Shared\Application\Tenant\TenantContext;
use OdontoApp\Shared\Application\Tenant\TenantNotResolved;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * TenantContext that also writes app.clinic_id on the application connection,
 * which the RLS policies read (ADR-0004 §3).
 *
 * The setting lives in the database session: it is applied now if the
 * connection is open, and again every time it opens or reconnects
 * (SharedServiceProvider listens to ConnectionEstablished). Leaving writes an
 * empty value: with no clinic, the policies see NULL and match no row.
 */
final class DatabaseTenantContext implements TenantContext
{
    private const string SET_CLINIC = "select set_config('app.clinic_id', ?, false)";

    private ?Uuid $clinicId = null;

    private DateTimeZone $timeZone;

    public function __construct(
        private readonly DatabaseManager $database,
        private readonly string $connectionName,
    ) {
        $this->timeZone = new DateTimeZone(Clock::DEFAULT_TIME_ZONE);
    }

    /**
     * @throws LogicException when another clinic is already active: leave() first
     */
    public function enter(Uuid $clinicId, DateTimeZone $timeZone): void
    {
        if ($this->clinicId !== null && ! $this->clinicId->equals($clinicId)) {
            throw new LogicException('The TenantContext already holds another clinic: leave() it first.');
        }

        $this->clinicId = $clinicId;
        $this->timeZone = $timeZone;
        $this->applyToOpenConnection();
    }

    public function leave(): void
    {
        $this->clinicId = null;
        $this->timeZone = new DateTimeZone(Clock::DEFAULT_TIME_ZONE);
        $this->applyToOpenConnection();
    }

    public function hasClinic(): bool
    {
        return $this->clinicId !== null;
    }

    public function clinicId(): Uuid
    {
        return $this->clinicId ?? throw TenantNotResolved::forClinicId();
    }

    public function timeZone(): DateTimeZone
    {
        return $this->timeZone;
    }

    public function connectionName(): string
    {
        return $this->connectionName;
    }

    /** Writes the current clinic (or none) on a connection that has just opened. */
    public function applyTo(Connection $connection): void
    {
        $connection->statement(self::SET_CLINIC, [$this->clinicId->value ?? '']);
    }

    private function applyToOpenConnection(): void
    {
        $connections = $this->database->getConnections();

        // Not opened yet: ConnectionEstablished applies it when it opens.
        if (isset($connections[$this->connectionName])) {
            $this->applyTo($connections[$this->connectionName]);
        }
    }
}
