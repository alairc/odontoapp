<?php

declare(strict_types=1);

namespace OdontoApp\Patients\Contracts\Events\V1;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\Event\IntegrationEvent;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The record of a patient changed (PRD-002 §3). Carries the same data as
 * PatientRegistered, so the projections of the agenda, the records and the
 * plans are replaced as they are. Never the full CPF.
 */
final readonly class PatientUpdated implements IntegrationEvent
{
    public function __construct(
        private Uuid $eventId,
        private DateTimeImmutable $occurredAt,
        public Uuid $patientId,
        public Uuid $clinicId,
        public string $name,
        public ?string $mobile,
        public ?string $maskedCpf,
        public ?string $birthDate,
    ) {}

    public static function name(): string
    {
        return 'patients.patient_updated.v1';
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
            'name' => $this->name,
            'mobile' => $this->mobile,
            'masked_cpf' => $this->maskedCpf,
            'birth_date' => $this->birthDate,
        ];
    }
}
