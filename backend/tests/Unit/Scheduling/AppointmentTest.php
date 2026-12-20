<?php

declare(strict_types=1);

use OdontoApp\Scheduling\Domain\Appointment;
use OdontoApp\Scheduling\Domain\AppointmentKind;
use OdontoApp\Scheduling\Domain\AppointmentStatus;
use OdontoApp\Scheduling\Domain\Event\AppointmentRescheduled;
use OdontoApp\Scheduling\Domain\Event\AppointmentStatusChanged;
use OdontoApp\Scheduling\Domain\ValueObject\AppointmentTime;
use OdontoApp\Scheduling\Domain\ValueObject\CalendarDate;
use OdontoApp\Scheduling\Domain\ValueObject\LocalTime;
use OdontoApp\Scheduling\Domain\ValueObject\WorkingHours;
use OdontoApp\Scheduling\Domain\Weekday;
use OdontoApp\Shared\Domain\Error\Reason;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\ValueObject\FreeText;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\IdentityAccess\Violated;
use Tests\Support\Scheduling\GridInput;

/*
 * An appointment and its time (RN-AGE-003 to 005, 010 to 012, 020), and how the
 * grid of the day takes it (RN-AGE-006, RN-AGE-021).
 */

mutates(Appointment::class, AppointmentTime::class, AppointmentStatus::class, WorkingHours::class, CalendarDate::class);

beforeEach(function (): void {
    $this->zone = new DateTimeZone('America/Sao_Paulo');
    $this->now = new DateTimeImmutable('2026-12-20 09:00:00', $this->zone);
    $this->id = static fn (string $n): Uuid => new Uuid("0193b4c2-0000-7000-8000-0000000000{$n}");
    $this->time = static fn (string $start = '09:00', string $end = '10:00', string $date = '2027-01-04'): AppointmentTime => AppointmentTime::fromInput($date, $start, $end);
    $this->codes = static fn (array $reasons): array => array_map(static fn (Reason $r): array => [$r->code, $r->details['start']], $reasons);
});

test('RN-AGE-003: a time needs a valid day, start and end, the end after the start; every error comes at once', function (): void {
    expect(Violated::fields(static fn () => AppointmentTime::fromInput('2027-02-30', '9:00', '25:00')))->toBe([
        ['DATE_INVALID', 'date'],
        ['TIME_INVALID', 'start'],
        ['TIME_INVALID', 'end'],
    ])
        ->and(Violated::fields(static fn () => AppointmentTime::fromInput(null, null, null)))->toBe([['DATE_INVALID', 'date'], ['TIME_INVALID', 'start'], ['TIME_INVALID', 'end']])
        ->and(Violated::fields(static fn () => AppointmentTime::fromInput('2027-01-04', '10:00', '10:00')))->toBe([['APPOINTMENT_END_BEFORE_START', 'end']])
        ->and(Violated::fields(static fn () => AppointmentTime::fromInput('2027-01-04', '10:30', '10:00')))->toBe([['APPOINTMENT_END_BEFORE_START', 'end']])
        ->and(fn () => new AppointmentTime(new CalendarDate('2027-01-04'), new LocalTime('10:00'), new LocalTime('10:00')))->toThrow(InvalidArgumentException::class);
});

test('RN-AGE-004: the end is exclusive: 09:00–10:00 overlaps the slots of 09:00 and 09:30, not 08:30 nor 10:00', function (): void {
    $time = ($this->time)();

    expect($time->minutes())->toBe(60)
        ->and($time->overlaps(new LocalTime('09:00'), 30))->toBeTrue()
        ->and($time->overlaps(new LocalTime('09:30'), 30))->toBeTrue()
        ->and($time->overlaps(new LocalTime('08:30'), 30))->toBeFalse()
        ->and($time->overlaps(new LocalTime('10:00'), 30))->toBeFalse()
        ->and($time->overlaps(new LocalTime('08:59'), 1))->toBeFalse()
        ->and($time->overlaps(new LocalTime('08:59'), 2))->toBeTrue()
        ->and($time->overlaps(new LocalTime('09:59'), 1))->toBeTrue();
});

test('RN-AGE-005: the day and times are read on the clinic\'s clock, and the instants follow its time zone', function (): void {
    $time = ($this->time)();
    $manaus = new DateTimeZone('America/Manaus');

    expect($time->startsAt($this->zone))->toEqual(new DateTimeImmutable('2027-01-04 12:00:00+00:00'))
        ->and($time->endsAt($this->zone))->toEqual(new DateTimeImmutable('2027-01-04 13:00:00+00:00'))
        ->and($time->startsAt($manaus))->toEqual(new DateTimeImmutable('2027-01-04 13:00:00+00:00'))
        ->and(AppointmentTime::between(new DateTimeImmutable('2027-01-05 01:30:00+00:00'), new DateTimeImmutable('2027-01-05 02:00:00+00:00'), $this->zone))
        ->toEqual(AppointmentTime::fromInput('2027-01-04', '22:30', '23:00'));
});

test('RN-AGE-011: a treatment has a patient and no description', function (): void {
    $appointment = Appointment::scheduleTreatment(($this->id)('01'), ($this->id)('02'), ($this->id)('03'), ($this->id)('04'), ($this->time)(), new FreeText('Trazer exames', 300), $this->zone, ($this->id)('05'), $this->now);

    expect($appointment->kind())->toBe(AppointmentKind::Treatment)
        ->and($appointment->patientId())->toEqual(($this->id)('04'))
        ->and($appointment->description())->toBeNull()
        ->and($appointment->note()?->value)->toBe('Trazer exames')
        ->and($appointment->status())->toBe(AppointmentStatus::Scheduled)
        ->and($appointment->startsAt())->toEqual(new DateTimeImmutable('2027-01-04 12:00:00+00:00'))
        ->and($appointment->endsAt())->toEqual(new DateTimeImmutable('2027-01-04 13:00:00+00:00'))
        ->and($appointment->clinicId())->toEqual(($this->id)('02'))
        ->and($appointment->professionalId())->toEqual(($this->id)('03'))
        ->and($appointment->createdBy())->toEqual(($this->id)('05'))
        ->and($appointment->createdAt())->toBe($this->now)
        ->and($appointment->updatedAt())->toBe($this->now)
        ->and($appointment->version())->toBe(0);
});

test('RN-AGE-012: a commitment has a description and no patient', function (): void {
    $appointment = Appointment::scheduleCommitment(($this->id)('01'), ($this->id)('02'), ($this->id)('03'), new FreeText('Congresso', 300), ($this->time)(), null, $this->zone, ($this->id)('05'), $this->now);

    expect($appointment->kind())->toBe(AppointmentKind::Commitment)
        ->and($appointment->patientId())->toBeNull()
        ->and($appointment->description()?->value)->toBe('Congresso')
        ->and($appointment->note())->toBeNull();
});

test('RN-AGE-012: a stored row that mixes the kinds is refused', function (): void {
    $restore = fn (AppointmentKind $kind, ?Uuid $patient, ?FreeText $description) => Appointment::restore(
        ($this->id)('01'), ($this->id)('02'), ($this->id)('03'), $kind, $patient, $description, null,
        new DateTimeImmutable('2027-01-04 12:00:00+00:00'), new DateTimeImmutable('2027-01-04 13:00:00+00:00'),
        AppointmentStatus::Confirmed, null, null, ($this->id)('05'), $this->now, $this->now, 3, $this->zone,
    );

    expect(fn () => $restore(AppointmentKind::Treatment, null, null))->toThrow(InvalidArgumentException::class, 'A treatment has a patient')
        ->and(fn () => $restore(AppointmentKind::Commitment, ($this->id)('04'), new FreeText('Congresso', 300)))->toThrow(InvalidArgumentException::class, 'A treatment has a patient')
        ->and(fn () => $restore(AppointmentKind::Commitment, null, null))->toThrow(InvalidArgumentException::class, 'A commitment has a description')
        ->and(fn () => $restore(AppointmentKind::Treatment, ($this->id)('04'), new FreeText('Congresso', 300)))->toThrow(InvalidArgumentException::class, 'A commitment has a description');

    $restored = $restore(AppointmentKind::Treatment, ($this->id)('04'), null);
    expect($restored->version())->toBe(3)
        ->and($restored->status())->toBe(AppointmentStatus::Confirmed)
        ->and($restored->time())->toEqual(($this->time)());
});

test('RN-AGE-010: every status but cancelled and missed keeps the time', function (): void {
    expect(AppointmentStatus::active())->toBe([AppointmentStatus::Scheduled, AppointmentStatus::Confirmed, AppointmentStatus::Attended])
        ->and(AppointmentStatus::Cancelled->isActive())->toBeFalse()
        ->and(AppointmentStatus::Missed->isActive())->toBeFalse();
});

test('RN-AGE-003: start and end fall on the slots of the grid of the day', function (): void {
    $grid = WorkingHours::fromInput(GridInput::of(['slot_minutes' => 30]));

    expect($grid->offSlotViolations(($this->time)('09:00', '10:30')))->toBe([])
        ->and(array_map(static fn (Violation $v): array => [$v->code, $v->field], $grid->offSlotViolations(($this->time)('09:15', '10:45'))))->toBe([['TIME_OFF_SLOT', 'start'], ['TIME_OFF_SLOT', 'end']])
        ->and($grid->offSlotViolations(($this->time)('09:00', '09:45'))[0]->field)->toBe('end')
        ->and(WorkingHours::fromInput(GridInput::of(['slot_minutes' => 15]))->offSlotViolations(($this->time)('09:15', '10:45')))->toBe([]);
});

test('RN-AGE-006: a day without attendance, or a time beyond its hours, is outside the working hours', function (): void {
    $grid = WorkingHours::fromInput(GridInput::of());

    expect($grid->refusals(($this->time)('08:00', '19:00')))->toBe([])
        ->and($grid->refusals(AppointmentTime::fromInput('2027-01-09', '08:00', '12:00')))->toBe([])
        ->and(($this->codes)($grid->refusals(($this->time)('07:30', '08:30'))))->toBe([['OUTSIDE_WORKING_HOURS', '07:30']])
        ->and(($this->codes)($grid->refusals(($this->time)('18:30', '19:30'))))->toBe([['OUTSIDE_WORKING_HOURS', '18:30']])
        ->and(($this->codes)($grid->refusals(AppointmentTime::fromInput('2027-01-05', '09:00', '10:00'))))->toBe([['OUTSIDE_WORKING_HOURS', '09:00']])
        ->and($grid->refusals(AppointmentTime::fromInput('2027-01-05', '09:00', '10:00'))[0]->details)->toBe(['date' => '2027-01-05', 'start' => '09:00', 'end' => '10:00']);
});

test('RN-AGE-020: each weekly block the time covers is a refusal, with the block\'s own times', function (): void {
    $grid = WorkingHours::fromInput(GridInput::of(['slot_minutes' => 60, 'weekly_blocks' => [['weekday' => 1, 'start' => '12:00'], ['weekday' => 1, 'start' => '14:00'], ['weekday' => 6, 'start' => '09:00']]]));

    expect($grid->refusals(($this->time)('11:00', '12:00')))->toBe([])
        ->and($grid->refusals(($this->time)('13:00', '14:00')))->toBe([])
        ->and($grid->refusals(AppointmentTime::fromInput('2027-01-11', '09:00', '10:00')))->toBe([])
        ->and(($this->codes)($grid->refusals(($this->time)('11:00', '15:00'))))->toBe([['SLOT_BLOCKED', '12:00'], ['SLOT_BLOCKED', '14:00']])
        ->and($grid->refusals(($this->time)('12:00', '13:00'))[0]->details)->toBe(['date' => '2027-01-04', 'start' => '12:00', 'end' => '13:00'])
        ->and($grid->refusals(($this->time)('12:00', '13:00'))[0]->message)->toBe('Este horário está bloqueado na agenda.')
        ->and(($this->codes)($grid->refusals(($this->time)('18:00', '20:00'))))->toBe([['OUTSIDE_WORKING_HOURS', '18:00']]);
});

test('RN-AGE-041: the weekday of a day of the calendar starts the week on Monday', function (): void {
    expect((new CalendarDate('2027-01-04'))->weekday())->toBe(Weekday::Monday)
        ->and((new CalendarDate('2027-01-10'))->weekday())->toBe(Weekday::Sunday);
});

test('RN-AGE-030: the transitions of the status table, and only them', function (): void {
    $allowed = [];

    foreach (AppointmentStatus::cases() as $from) {
        foreach (AppointmentStatus::cases() as $to) {
            if ($from->canBecome($to)) {
                $allowed[] = "{$from->value}>{$to->value}";
            }
        }
    }

    expect($allowed)->toBe([
        'scheduled>confirmed', 'scheduled>cancelled', 'scheduled>missed', 'scheduled>attended',
        'confirmed>scheduled', 'confirmed>cancelled', 'confirmed>missed', 'confirmed>attended',
        'cancelled>scheduled',
        'missed>scheduled',
        'attended>confirmed',
    ]);
});

test('RN-AGE-034: a status change records who, when, from, to and the reason', function (): void {
    $appointment = Appointment::scheduleCommitment(($this->id)('01'), ($this->id)('02'), ($this->id)('03'), new FreeText('Congresso', 300), ($this->time)(), null, $this->zone, ($this->id)('05'), $this->now);

    $appointment->changeStatus(AppointmentStatus::Cancelled, new FreeText('Imprevisto', 300), ($this->id)('06'), ($this->id)('07'), $this->now->modify('+1 hour'), new CalendarDate('2026-12-20'));
    $event = $appointment->releaseEvents()[0];

    expect($appointment->status())->toBe(AppointmentStatus::Cancelled)
        ->and($appointment->updatedAt())->toEqual($this->now->modify('+1 hour'))
        ->and($event)->toBeInstanceOf(AppointmentStatusChanged::class)
        ->and($event->from)->toBe(AppointmentStatus::Scheduled)
        ->and($event->to)->toBe(AppointmentStatus::Cancelled)
        ->and($event->changedBy)->toEqual(($this->id)('06'))
        ->and($event->eventId)->toEqual(($this->id)('07'))
        ->and($event->reason?->value)->toBe('Imprevisto');
});

test('RN-AGE-033: missed and attended only from the start of the appointment on', function (): void {
    $appointment = Appointment::scheduleTreatment(($this->id)('01'), ($this->id)('02'), ($this->id)('03'), ($this->id)('04'), ($this->time)(), null, $this->zone, ($this->id)('05'), $this->now);
    $today = new CalendarDate('2027-01-04');
    $before = new DateTimeImmutable('2027-01-04 08:59:59', $this->zone);
    $start = new DateTimeImmutable('2027-01-04 09:00:00', $this->zone);

    foreach ([AppointmentStatus::Missed, AppointmentStatus::Attended] as $to) {
        expect(Violated::fields(fn () => $appointment->changeStatus($to, null, ($this->id)('06'), ($this->id)('07'), $before, $today)))->toBe([['APPOINTMENT_NOT_STARTED', null]]);
    }

    $appointment->changeStatus(AppointmentStatus::Attended, null, ($this->id)('06'), ($this->id)('07'), $start, $today);
    expect($appointment->status())->toBe(AppointmentStatus::Attended);
});

test('RN-AGE-036: attended goes back to confirmed only on its day and with a reason', function (): void {
    $appointment = Appointment::scheduleTreatment(($this->id)('01'), ($this->id)('02'), ($this->id)('03'), ($this->id)('04'), ($this->time)(), null, $this->zone, ($this->id)('05'), $this->now);
    $at = new DateTimeImmutable('2027-01-04 10:00:00', $this->zone);
    $appointment->changeStatus(AppointmentStatus::Attended, null, ($this->id)('06'), ($this->id)('07'), $at, new CalendarDate('2027-01-04'));

    expect(Violated::fields(fn () => $appointment->changeStatus(AppointmentStatus::Confirmed, null, ($this->id)('06'), ($this->id)('08'), $at, new CalendarDate('2027-01-04'))))->toBe([['REVERSAL_REASON_REQUIRED', 'reason']])
        ->and(Violated::error(fn () => $appointment->changeStatus(AppointmentStatus::Confirmed, new FreeText('Engano', 300), ($this->id)('06'), ($this->id)('08'), $at, new CalendarDate('2027-01-05')))->reasons[0]->details)->toBe(['from' => 'attended', 'to' => 'confirmed'])
        ->and(Violated::fields(fn () => $appointment->changeStatus(AppointmentStatus::Scheduled, new FreeText('Engano', 300), ($this->id)('06'), ($this->id)('08'), $at, new CalendarDate('2027-01-04'))))->toBe([['INVALID_STATUS_TRANSITION', null]]);

    $appointment->changeStatus(AppointmentStatus::Confirmed, new FreeText('Engano', 300), ($this->id)('06'), ($this->id)('08'), $at, new CalendarDate('2027-01-04'));
    expect($appointment->status())->toBe(AppointmentStatus::Confirmed);
});

test('RN-AGE-013: rescheduling moves the time and the instants; cancelled and missed are not moved', function (): void {
    $appointment = Appointment::scheduleCommitment(($this->id)('01'), ($this->id)('02'), ($this->id)('03'), new FreeText('Congresso', 300), ($this->time)(), null, $this->zone, ($this->id)('05'), $this->now);
    $later = ($this->time)('14:00', '15:30', '2027-01-05');

    $appointment->reschedule($later, $this->zone, ($this->id)('07'), $this->now);
    $event = $appointment->releaseEvents()[0];

    expect($appointment->time())->toBe($later)
        ->and($appointment->startsAt())->toEqual(new DateTimeImmutable('2027-01-05 17:00:00+00:00'))
        ->and($appointment->endsAt())->toEqual(new DateTimeImmutable('2027-01-05 18:30:00+00:00'))
        ->and($event)->toBeInstanceOf(AppointmentRescheduled::class)
        ->and($event->from)->toEqual(($this->time)())
        ->and($event->to)->toBe($later);

    foreach ([AppointmentStatus::Cancelled, AppointmentStatus::Missed] as $status) {
        $stopped = Appointment::restore(($this->id)('01'), ($this->id)('02'), ($this->id)('03'), AppointmentKind::Commitment, null, new FreeText('Congresso', 300), null, $this->now, $this->now->modify('+30 minutes'), $status, null, null, ($this->id)('05'), $this->now, $this->now, 2, $this->zone);
        expect(Violated::fields(fn () => $stopped->reschedule($later, $this->zone, ($this->id)('07'), $this->now)))->toBe([['APPOINTMENT_NOT_RESCHEDULABLE', null]]);
    }
});

test('RN-AGE-031: the reminder mark keeps the first who and when, clears, and only on scheduled or confirmed', function (): void {
    $appointment = Appointment::scheduleCommitment(($this->id)('01'), ($this->id)('02'), ($this->id)('03'), new FreeText('Congresso', 300), ($this->time)(), null, $this->zone, ($this->id)('05'), $this->now);
    $later = $this->now->modify('+1 hour');

    $appointment->markReminder(true, ($this->id)('06'), $this->now);
    $appointment->markReminder(true, ($this->id)('08'), $later);
    expect($appointment->reminderDoneBy())->toEqual(($this->id)('06'))
        ->and($appointment->reminderDoneAt())->toBe($this->now)
        ->and($appointment->status())->toBe(AppointmentStatus::Scheduled);

    $appointment->markReminder(false, ($this->id)('08'), $later);
    expect($appointment->reminderDoneAt())->toBeNull()
        ->and($appointment->reminderDoneBy())->toBeNull()
        ->and($appointment->updatedAt())->toBe($later);

    $appointment->changeStatus(AppointmentStatus::Confirmed, null, ($this->id)('06'), ($this->id)('07'), $later, new CalendarDate('2026-12-20'));
    $appointment->markReminder(true, ($this->id)('08'), $later);
    expect($appointment->reminderDoneBy())->toEqual(($this->id)('08'));

    foreach ([AppointmentStatus::Cancelled, AppointmentStatus::Missed, AppointmentStatus::Attended] as $status) {
        $closed = Appointment::restore(($this->id)('01'), ($this->id)('02'), ($this->id)('03'), AppointmentKind::Commitment, null, new FreeText('Congresso', 300), null, $this->now, $this->now->modify('+30 minutes'), $status, null, null, ($this->id)('05'), $this->now, $this->now, 2, $this->zone);
        expect(Violated::fields(fn () => $closed->markReminder(true, ($this->id)('06'), $this->now)))->toBe([['REMINDER_NOT_ALLOWED', null]]);
    }

    expect(fn () => Appointment::restore(($this->id)('01'), ($this->id)('02'), ($this->id)('03'), AppointmentKind::Commitment, null, new FreeText('Congresso', 300), null, $this->now, $this->now->modify('+30 minutes'), AppointmentStatus::Scheduled, $this->now, null, ($this->id)('05'), $this->now, $this->now, 2, $this->zone))
        ->toThrow(InvalidArgumentException::class, 'A reminder mark has both who and when');
});

test('RN-AGE-015: the note changes or clears in any status', function (): void {
    $appointment = Appointment::restore(($this->id)('01'), ($this->id)('02'), ($this->id)('03'), AppointmentKind::Commitment, null, new FreeText('Congresso', 300), new FreeText('Antiga', 300), $this->now, $this->now->modify('+30 minutes'), AppointmentStatus::Cancelled, null, null, ($this->id)('05'), $this->now, $this->now, 2, $this->zone);
    $later = $this->now->modify('+1 hour');

    $appointment->changeNote(new FreeText('Nova', 300), $later);
    expect($appointment->note()?->value)->toBe('Nova')->and($appointment->updatedAt())->toBe($later);

    $appointment->changeNote(null, $later);
    expect($appointment->note())->toBeNull();
});
