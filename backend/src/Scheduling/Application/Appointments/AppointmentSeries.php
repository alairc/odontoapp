<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Application\Appointments;

use OdontoApp\Scheduling\Application\Holidays\HolidayCalendar;
use OdontoApp\Scheduling\Domain\AppointmentKind;
use OdontoApp\Scheduling\Domain\ClinicHoliday;
use OdontoApp\Scheduling\Domain\ValueObject\CalendarDate;
use OdontoApp\Scheduling\Domain\ValueObject\Occurrence;
use OdontoApp\Scheduling\Domain\ValueObject\Repetition;
use OdontoApp\Scheduling\Domain\ValueObject\WorkingHours;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Reason;
use OdontoApp\Shared\Domain\Error\Violations;

/**
 * Reads a repeated booking and works out each date (RN-AGE-012, RN-AGE-017),
 * for the preview and for the booking, which both go through here:
 *
 * - a treatment skips each date the agenda refuses, the same refusals as a
 *   single booking (AppointmentChecks::refusals), plus a day the month lacks
 *   and a time off the slots of that day's grid;
 * - a commitment skips the days without attendance and the days a holiday of
 *   the clinic closes (D-063); any other refusal is a conflict.
 */
final readonly class AppointmentSeries
{
    public const string DATE_NOT_IN_MONTH = 'DATE_NOT_IN_MONTH';

    public const string TIME_OFF_SLOT = 'TIME_OFF_SLOT';

    /** What makes a commitment's day "without attendance" instead of a conflict (D-063). */
    private const array CLOSED_DAY = [WorkingHours::OUTSIDE_WORKING_HOURS, ClinicHoliday::HOLIDAY_BLOCKED];

    public function __construct(
        private AppointmentForm $form,
        private AppointmentChecks $checks,
        private HolidayCalendar $holidays,
    ) {}

    /**
     * The caller has already checked the permission and the agenda.
     *
     * @throws DomainException VALIDATION_FAILED, with every broken field
     */
    public function plan(AppointmentSeriesCommand $command): SeriesPlan
    {
        $violations = new Violations;
        $draft = $this->form->read($command->booking, $violations);
        $repetition = $this->repetition($command, $violations);
        $leftOut = $this->leftOut($command, $violations);
        $violations->throwIfAny();

        /** @var AppointmentDraft $draft */
        /** @var Repetition $repetition */
        return new SeriesPlan($draft, array_map(
            fn (Occurrence $occurrence): SeriesDate => $this->date($draft, $occurrence, $leftOut),
            $repetition->occurrences($draft->time->date),
        ));
    }

    /** Repetition of a treatment (every, times) or of a commitment (until), as the kind asks. */
    private function repetition(AppointmentSeriesCommand $command, Violations $violations): ?Repetition
    {
        $kind = AppointmentKind::tryFrom((string) $command->booking->kind);
        $first = self::quietDate($command->booking->date);

        return match (true) {
            $kind === AppointmentKind::Treatment => $violations->collect('repeat', static fn (): Repetition => Repetition::ofTreatment($command->every, $command->times)),
            $kind === AppointmentKind::Commitment && $first !== null => $violations->collect('repeat', static fn (): Repetition => Repetition::dailyUntil($command->until, $first)),
            default => null,
        };
    }

    /**
     * The dates the user unchecked in the preview (only a treatment's).
     *
     * @return list<string>
     */
    private function leftOut(AppointmentSeriesCommand $command, Violations $violations): array
    {
        $dates = [];

        foreach ($command->except as $index => $value) {
            $date = $violations->collect("repeat.except.{$index}", static fn (): CalendarDate => new CalendarDate($value));

            if ($date !== null) {
                $dates[] = $date->value;
            }
        }

        return $dates;
    }

    /**
     * @param  list<string>  $leftOut
     */
    private function date(AppointmentDraft $draft, Occurrence $occurrence, array $leftOut): SeriesDate
    {
        $date = $occurrence->date;

        if ($date === null) {
            $day = $draft->time->date->dayOfMonth();

            return new SeriesDate($occurrence, SeriesDate::SKIPPED, null, [
                new Reason(self::DATE_NOT_IN_MONTH, "Este mês não tem o dia {$day}.", ['month' => $occurrence->month]),
            ]);
        }

        $time = $draft->on($date);

        if (in_array($date->value, $leftOut, true)) {
            return new SeriesDate($occurrence, SeriesDate::LEFT_OUT, $time);
        }

        $grid = $this->form->gridOn($draft->professionalId, $date);
        $refusals = [...self::offSlot($grid, $draft, $date), ...$this->checks->refusals($draft->professionalId, $time, $grid)];

        if ($draft->kind === AppointmentKind::Commitment) {
            $closed = self::closedDay($grid, $date, $refusals);

            if ($closed !== []) {
                return new SeriesDate($occurrence, SeriesDate::SKIPPED, $time, $closed);
            }

            if ($refusals !== []) {
                return new SeriesDate($occurrence, SeriesDate::CONFLICT, $time, $refusals);
            }
        } elseif ($refusals !== []) {
            return new SeriesDate($occurrence, SeriesDate::SKIPPED, $time, $refusals);
        }

        return new SeriesDate(
            $occurrence,
            SeriesDate::FREE,
            $time,
            [],
            $this->checks->warnings($draft->professionalId, $draft->patientId, $time),
            $this->holidays->on($date),
        );
    }

    /**
     * A later date may fall under a grid with another slot (RN-AGE-002, RN-AGE-003).
     *
     * @return list<Reason>
     */
    private static function offSlot(WorkingHours $grid, AppointmentDraft $draft, CalendarDate $date): array
    {
        if ($grid->offSlotViolations($draft->on($date)) === []) {
            return [];
        }

        return [new Reason(self::TIME_OFF_SLOT, 'Este horário não cai nos horários da grade deste dia.', [
            'date' => $date->value,
            'start' => $draft->time->start->value(),
            'end' => $draft->time->end->value(),
        ])];
    }

    /**
     * A commitment's day without attendance or closed by a holiday of the clinic (D-063).
     *
     * @param  list<Reason>  $refusals
     * @return list<Reason>
     */
    private static function closedDay(WorkingHours $grid, CalendarDate $date, array $refusals): array
    {
        $withoutAttendance = $grid->day($date->weekday()) === null;

        return array_values(array_filter(
            $refusals,
            static fn (Reason $reason): bool => in_array($reason->code, self::CLOSED_DAY, true)
                && ($reason->code !== WorkingHours::OUTSIDE_WORKING_HOURS || $withoutAttendance),
        ));
    }

    /** The first date, when valid; the form reports it otherwise. */
    private static function quietDate(?string $date): ?CalendarDate
    {
        try {
            return new CalendarDate((string) $date);
        } catch (DomainException) {
            return null;
        }
    }
}
