<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Application\Agenda;

use OdontoApp\Patients\Contracts\ClinicPatients;
use OdontoApp\Scheduling\Application\Holidays\HolidayCalendar;
use OdontoApp\Scheduling\Application\Waitlist\WaitlistBoard;
use OdontoApp\Scheduling\Application\Waitlist\WaitlistSnapshot;
use OdontoApp\Scheduling\Domain\AgendaBlock;
use OdontoApp\Scheduling\Domain\AgendaBlockRepository;
use OdontoApp\Scheduling\Domain\AgendaRepository;
use OdontoApp\Scheduling\Domain\Appointment;
use OdontoApp\Scheduling\Domain\AppointmentRepository;
use OdontoApp\Scheduling\Domain\ValueObject\AppointmentTime;
use OdontoApp\Scheduling\Domain\ValueObject\CalendarDate;
use OdontoApp\Scheduling\Domain\ValueObject\Holiday;
use OdontoApp\Scheduling\Domain\ValueObject\WorkingHours;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The days of one or more agendas, as the week, the day and the side-by-side
 * views draw them (RN-AGE-041, RN-AGE-044, RN-AGE-046, T-179). Each day of
 * each professional follows that professional's grid on that day:
 *
 * - whether it is a day of attendance, its hours and slot (RN-AGE-002, 006);
 * - the slots closed every week, consecutive ones joined (RN-AGE-021);
 * - the one-off blocks, with hours and reason (RN-AGE-022, 044);
 * - the holidays of the day, and whether one of the clinic's closes it (RN-AGE-040);
 * - every appointment, in any status: a cancelled or missed one still shows,
 *   struck through, and counts in the cards of the prototype; a treatment
 *   shows the patient's name and the status, a commitment its description
 *   (RN-AGE-044). A removed patient's appointments are left out (RN-AGE-043);
 * - the times freed by a cancellation or a rescheduling that are still ahead
 *   and still free, each with how many waiting-list requests suit it (RN-AGE-051).
 *
 * @phpstan-import-type AgendaAppointmentData from AgendaAppointmentView
 *
 * @phpstan-type AgendaDayData array{
 *     date: string,
 *     weekday: int,
 *     working: bool,
 *     hours: array{start: string, end: string}|null,
 *     slot_minutes: int,
 *     closed: bool,
 *     holidays: list<array{name: string, source: string, blocks_agenda: bool}>,
 *     weekly_blocks: list<array{start: string, end: string}>,
 *     blocks: list<array{id: string, start: string|null, end: string|null, reason: string|null}>,
 *     appointments: list<AgendaAppointmentData>,
 *     released: list<array{start: string, end: string, waitlist: int}>,
 * }
 */
final readonly class AgendaDays
{
    public function __construct(
        private AgendaRepository $agendas,
        private AppointmentRepository $appointments,
        private AgendaBlockRepository $blocks,
        private HolidayCalendar $holidays,
        private ClinicPatients $patients,
        private WaitlistBoard $waitlist,
        private Clock $clock,
    ) {}

    /**
     * Every day from one date to the other, both included, of each professional, in the order given.
     *
     * @param  list<Uuid>  $professionalIds
     * @return list<list<AgendaDayData>> one list of days per professional
     */
    public function of(array $professionalIds, CalendarDate $from, CalendarDate $to): array
    {
        $timeZone = $this->clock->timeZone();
        $holidays = $this->holidays->between($from, $to);
        $appointments = array_map(
            fn (Uuid $id): array => $this->appointments->between($id, $from->midnight($timeZone), $to->addDays(1)->midnight($timeZone)),
            $professionalIds,
        );
        $names = $this->patients->activeNames(self::patientIds(array_merge([], ...$appointments)));

        $now = $this->clock->now();
        $fromInstant = max($from->midnight($timeZone), $now);
        $untilInstant = $to->addDays(1)->midnight($timeZone);
        $snapshot = null;
        $agendas = [];

        foreach ($professionalIds as $index => $professionalId) {
            $agenda = $this->agendas->findByProfessional($professionalId);
            $blocks = $this->blocks->overlapping($professionalId, $from, $to);
            $released = $fromInstant < $untilInstant ? $this->appointments->releasedBetween($professionalId, $fromInstant, $untilInstant) : [];
            $days = [];

            if ($released !== [] && $snapshot === null) {
                $snapshot = $this->waitlist->load();
            }

            for ($date = $from; ! $to->isBefore($date); $date = $date->addDays(1)) {
                $grid = $agenda?->workingHoursOn($date) ?? WorkingHours::defaults();
                $dayHolidays = array_values(array_filter($holidays, static fn (Holiday $holiday): bool => $holiday->date->equals($date)));
                $dayBlocks = array_values(array_filter($blocks, static fn (AgendaBlock $block): bool => $block->includes($date)));
                $dayAppointments = array_values(array_filter($appointments[$index], static fn (Appointment $appointment): bool => $appointment->time()->date->equals($date)));

                $days[] = self::day($date, $grid, $dayHolidays, $dayBlocks, $dayAppointments, $names, self::released(
                    $professionalId,
                    array_values(array_filter($released, static fn (AppointmentTime $time): bool => $time->date->equals($date))),
                    $grid,
                    $dayHolidays,
                    $dayBlocks,
                    $dayAppointments,
                    $snapshot,
                ));
            }

            $agendas[] = $days;
        }

        return $agendas;
    }

    /**
     * The freed times of the day that nothing took since: no active
     * appointment, no block, inside the grid, not on a closing holiday; with
     * the count of waiting-list requests that suit each (RN-AGE-051).
     *
     * @param  list<AppointmentTime>  $released
     * @param  list<Holiday>  $holidays
     * @param  list<AgendaBlock>  $blocks
     * @param  list<Appointment>  $appointments
     * @return list<array{start: string, end: string, waitlist: int}>
     */
    private static function released(Uuid $professionalId, array $released, WorkingHours $grid, array $holidays, array $blocks, array $appointments, ?WaitlistSnapshot $snapshot): array
    {
        if ($released === [] || array_filter($holidays, static fn (Holiday $holiday): bool => $holiday->blocksAgenda) !== []) {
            return [];
        }

        $free = [];

        foreach ($released as $time) {
            $taken = array_filter(
                $appointments,
                static fn (Appointment $appointment): bool => $appointment->status()->isActive() && $time->overlaps($appointment->time()->start, $appointment->time()->minutes()),
            ) !== [];
            $blocked = array_filter($blocks, static fn (AgendaBlock $block): bool => $block->covers($time)) !== [];

            if (! $taken && ! $blocked && $grid->refusals($time) === []) {
                $free[] = [
                    'start' => $time->start->value(),
                    'end' => $time->end->value(),
                    'waitlist' => $snapshot === null ? 0 : count(WaitlistBoard::matching($snapshot, $professionalId, $time)),
                ];
            }
        }

        return $free;
    }

    /**
     * @param  list<Holiday>  $holidays
     * @param  list<AgendaBlock>  $blocks
     * @param  list<Appointment>  $appointments
     * @param  array<string, string>  $names
     * @param  list<array{start: string, end: string, waitlist: int}>  $released
     * @return AgendaDayData
     */
    private static function day(CalendarDate $date, WorkingHours $grid, array $holidays, array $blocks, array $appointments, array $names, array $released): array
    {
        $weekday = $date->weekday();
        $hours = $grid->day($weekday);
        $shown = array_values(array_filter(
            $appointments,
            static fn (Appointment $appointment): bool => $appointment->patientId() === null || isset($names[$appointment->patientId()->value]),
        ));

        return [
            'date' => $date->value,
            'weekday' => $weekday->value,
            'working' => $hours !== null,
            'hours' => $hours === null ? null : ['start' => $hours->start->value(), 'end' => $hours->end->value()],
            'slot_minutes' => $grid->slot->minutes,
            'closed' => array_filter($holidays, static fn (Holiday $holiday): bool => $holiday->blocksAgenda) !== [],
            'holidays' => array_map(static fn (Holiday $holiday): array => [
                'name' => $holiday->name,
                'source' => $holiday->source,
                'blocks_agenda' => $holiday->blocksAgenda,
            ], $holidays),
            'weekly_blocks' => array_map(
                static fn (array $range): array => ['start' => $range[0]->value(), 'end' => $range[1]->value()],
                $grid->weeklyBlockRanges($weekday),
            ),
            'blocks' => array_map(static fn (AgendaBlock $block): array => [
                'id' => $block->id->value,
                'start' => $block->start?->value(),
                'end' => $block->end?->value(),
                'reason' => $block->reason?->value,
            ], $blocks),
            'appointments' => array_map(static fn (Appointment $appointment): array => AgendaAppointmentView::of($appointment, $names), $shown),
            'released' => $released,
        ];
    }

    /**
     * @param  list<Appointment>  $appointments
     * @return list<Uuid>
     */
    public static function patientIds(array $appointments): array
    {
        $ids = [];

        foreach ($appointments as $appointment) {
            $id = $appointment->patientId();

            if ($id !== null) {
                $ids[$id->value] = $id;
            }
        }

        return array_values($ids);
    }
}
