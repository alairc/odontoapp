<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Application\Agenda;

use OdontoApp\Patients\Contracts\ClinicPatients;
use OdontoApp\Scheduling\Application\WorkingHours\ProfessionalAgendas;
use OdontoApp\Scheduling\Domain\Appointment;
use OdontoApp\Scheduling\Domain\AppointmentRepository;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Searches one agenda by the patient's name, inside the clinic (RN-AGE-045,
 * T-181): from 3 characters, without accents or case, as the search of
 * patients (RN-PAC-020). The appointments come in any status, split into the
 * upcoming ones (the soonest first) and the past ones (the latest first), up
 * to 20 of each. A removed patient is not found (RN-AGE-043).
 *
 * @phpstan-type FoundAppointmentData array{date: string, id: string, kind: string, status: string, start: string, end: string, patient_id: string|null, patient_name: string|null, description: string|null, reminder_done: bool, version: int}
 */
#[NoPermissionRequired(reason: 'Every member of the clinic sees every agenda (RN-AGE-048, D-062).')]
final readonly class SearchAgenda
{
    public const int MIN_LENGTH = 3;

    public const int MAX_LENGTH = 100;

    public const int LIMIT = 20;

    /** Patients whose name matches, at most: a wider text has to be more precise. */
    public const int PATIENT_LIMIT = 500;

    public function __construct(
        private ProfessionalAgendas $professionals,
        private ClinicPatients $patients,
        private AppointmentRepository $appointments,
        private Clock $clock,
    ) {}

    /**
     * @return array{upcoming: list<FoundAppointmentData>, past: list<FoundAppointmentData>}
     *
     * @throws DomainException PROFESSIONAL_NOT_FOUND or VALIDATION_FAILED (q)
     */
    public function handle(Uuid $professionalId, ?string $query): array
    {
        $this->professionals->assertHasAgenda($professionalId);

        $text = trim((string) preg_replace('/\s+/u', ' ', (string) $query));
        $length = mb_strlen($text);

        if ($length < self::MIN_LENGTH || $length > self::MAX_LENGTH) {
            throw DomainException::businessRule('VALIDATION_FAILED', 'Há dados inválidos. Corrija os campos indicados.', new Violation(
                'AGENDA_SEARCH_LENGTH',
                'Busque com 3 a 100 caracteres.',
                'q',
            ));
        }

        $names = $this->patients->withNameContaining($text, self::PATIENT_LIMIT);
        $ids = array_map(static fn (string $id): Uuid => new Uuid($id), array_keys($names));
        $now = $this->clock->now();
        $found = fn (bool $upcoming): array => array_map(
            static fn (Appointment $appointment): array => ['date' => $appointment->time()->date->value, ...AgendaAppointmentView::of($appointment, $names)],
            $this->appointments->ofPatients($professionalId, $ids, $now, $upcoming, self::LIMIT),
        );

        return ['upcoming' => $found(true), 'past' => $found(false)];
    }
}
