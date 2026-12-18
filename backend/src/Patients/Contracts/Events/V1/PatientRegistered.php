<?php

declare(strict_types=1);

namespace OdontoApp\Patients\Contracts\Events\V1;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\Event\IntegrationEvent;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * A new patient exists (PRD-002 §3). Carries what the agenda, the records and
 * the plans show in their own projections: name, mobile, masked CPF and birth
 * date. Never the full CPF.
 */
final readonly class PatientRegistered implements IntegrationEvent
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
        return 'patients.patient_registered.v1';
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
