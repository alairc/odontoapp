<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Application\Agenda;

use OdontoApp\IdentityAccess\Contracts\Members\ClinicProfessionals;
use OdontoApp\Patients\Contracts\ClinicPatients;
use OdontoApp\Scheduling\Application\WorkingHours\ProfessionalAgendas;
use OdontoApp\Scheduling\Domain\Appointment;
use OdontoApp\Scheduling\Domain\AppointmentRepository;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The warning of RN-AGE-047 (D-065, T-187): the future active appointments
 * (Agendado or Confirmado, not yet over) of professionals who no longer have
 * an agenda, removed or turned into collaborators, for the front desk to
 * reschedule with someone else or cancel. Nothing is cancelled here. Grouped
 * by professional, by name; the appointments by start. Read on the spot, so a
 * reactivated professional leaves the warning at once.
 *
 * @phpstan-import-type FoundAppointmentData from SearchAgenda
 *
 * @phpstan-type RemovedProfessionalData array{professional_id: string, professional_name: string, appointments: list<FoundAppointmentData>}
 */
#[NoPermissionRequired(reason: 'Every member of the clinic sees every agenda (RN-AGE-048, D-062).')]
final readonly class RemovedProfessionalAppointments
{
    public function __construct(
        private AppointmentRepository $appointments,
        private ProfessionalAgendas $agendas,
        private ClinicProfessionals $professionals,
        private ClinicPatients $patients,
        private Clock $clock,
    ) {}

    /**
     * @return list<RemovedProfessionalData>
     */
    public function handle(): array
    {
        $now = $this->clock->now();
        $removed = array_values(array_filter(
            $this->appointments->professionalsWithActiveFrom($now),
            fn (Uuid $id): bool => ! $this->agendas->hasAgenda($id),
        ));

        if ($removed === []) {
            return [];
        }

        $professionalNames = $this->professionals->names($removed);
        $groups = [];

        foreach ($removed as $professionalId) {
            $appointments = $this->appointments->activeBetween($professionalId, $now);
            $patientIds = array_values(array_unique(array_filter(array_map(
                static fn (Appointment $appointment): ?string => $appointment->patientId()?->value,
                $appointments,
            ))));
            $patientNames = $this->patients->activeNames(array_map(static fn (string $id): Uuid => new Uuid($id), $patientIds));
            $shown = array_values(array_filter(
                $appointments,
                static fn (Appointment $appointment): bool => $appointment->patientId() === null || isset($patientNames[$appointment->patientId()->value]),
            ));

            if ($shown === []) {
                continue;
            }

            $groups[] = [
                'professional_id' => $professionalId->value,
                'professional_name' => $professionalNames[$professionalId->value] ?? '',
                'appointments' => array_map(
                    static fn (Appointment $appointment): array => ['date' => $appointment->time()->date->value, ...AgendaAppointmentView::of($appointment, $patientNames)],
                    $shown,
                ),
            ];
        }

        usort($groups, static fn (array $a, array $b): int => [mb_strtolower($a['professional_name']), $a['professional_id']] <=> [mb_strtolower($b['professional_name']), $b['professional_id']]);

        return $groups;
    }
}
