<?php

declare(strict_types=1);

namespace OdontoApp\Clinics\Contracts\Events\V1;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\Event\IntegrationEvent;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * A new account exists. Carries what other modules need to start working for it:
 * trade name, time zone and the city/state of the commercial address (holidays of
 * the agenda, RN-ASS-029). No document, phone or e-mail.
 */
final readonly class ClinicRegistered implements IntegrationEvent
{
    public function __construct(
        private Uuid $eventId,
        private DateTimeImmutable $occurredAt,
        public Uuid $clinicId,
        public string $tradeName,
        public string $timeZone,
        public string $commercialCity,
        public string $commercialState,
    ) {}

    public static function name(): string
    {
        return 'clinics.clinic_registered.v1';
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
            'clinic_id' => $this->clinicId->value,
            'trade_name' => $this->tradeName,
            'time_zone' => $this->timeZone,
            'commercial_city' => $this->commercialCity,
            'commercial_state' => $this->commercialState,
        ];
    }
}
