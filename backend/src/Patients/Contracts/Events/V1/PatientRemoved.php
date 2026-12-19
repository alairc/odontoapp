<?php

declare(strict_types=1);

namespace OdontoApp\Patients\Contracts\Events\V1;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\Event\IntegrationEvent;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * A patient was removed (RN-PAC-030, PRD-002 §3): the agenda and the searches
 * of the other modules stop offering them; the records stay (CA-PAC-004).
 */
final readonly class PatientRemoved implements IntegrationEvent
{
    public function __construct(
        private Uuid $eventId,
        private DateTimeImmutable $occurredAt,
        public Uuid $patientId,
        public Uuid $clinicId,
    ) {}

    public static function name(): string
    {
        return 'patients.patient_removed.v1';
    }

    public function eventId(): Uuid
    {
        return $this->eventId;
    }

    public function occurredAt(): DateTimeImmutable
    {
        return $this->occurredAt;
    }

    public function payload(): array
    {
        return [
            'patient_id' => $this->patientId->value,
            'clinic_id' => $this->clinicId->value,
        ];
    }
}
