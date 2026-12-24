<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Contracts\Events\V1;

use DateTimeImmutable;
use DateTimeZone;
use OdontoApp\Shared\Domain\Event\IntegrationEvent;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Common shape of the appointment events (RN-AGE-034): which appointment, on
 * which agenda, for which patient (null for a commitment), its time after the
 * change, in UTC, and who made the change. No note nor reason: they are free
 * text and may carry clinical content (S-10).
 */
abstract readonly class AppointmentEvent implements IntegrationEvent
{
    public function __construct(
        private Uuid $eventId,
        private DateTimeImmutable $occurredAt,
        public Uuid $appointmentId,
        public Uuid $clinicId,
        public Uuid $professionalId,
        public ?Uuid $patientId,
        public string $kind,
        public DateTimeImmutable $startsAt,
        public DateTimeImmutable $endsAt,
        public Uuid $changedBy,
    ) {}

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
        $utc = new DateTimeZone('UTC');

        return [
            'appointment_id' => $this->appointmentId->value,
            'clinic_id' => $this->clinicId->value,
            'professional_id' => $this->professionalId->value,
            'patient_id' => $this->patientId?->value,
            'kind' => $this->kind,
            'starts_at' => $this->startsAt->setTimezone($utc)->format(DATE_ATOM),
            'ends_at' => $this->endsAt->setTimezone($utc)->format(DATE_ATOM),
            'changed_by' => $this->changedBy->value,
        ];
    }
}
