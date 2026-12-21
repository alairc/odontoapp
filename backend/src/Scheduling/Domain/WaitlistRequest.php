<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Domain;

use DateTimeImmutable;
use OdontoApp\Scheduling\Domain\ValueObject\AppointmentTime;
use OdontoApp\Scheduling\Domain\ValueObject\CalendarDate;
use OdontoApp\Shared\Domain\Aggregate\AggregateRoot;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\ValueObject\FreeText;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * A request on the waiting list for a fit-in (RN-AGE-050): an active patient,
 * one professional or any of them, preferred weekdays and shift (none = any),
 * an optional last day and a note. It leaves the list when fitted into the
 * agenda or closed by hand (RN-AGE-052), and by itself after its last day; a
 * request that left stays in the patient's history.
 *
 * @phpstan-type WaitlistInput array{weekdays?: mixed, shift?: string|null, until?: string|null, note?: string|null}
 */
final class WaitlistRequest extends AggregateRoot
{
    public const int NOTE_MAX_LENGTH = 300;

    /**
     * @param  list<Weekday>  $weekdays
     */
    private function __construct(
        private readonly Uuid $id,
        private readonly Uuid $clinicId,
        private readonly Uuid $patientId,
        private ?Uuid $professionalId,
        private array $weekdays,
        private WaitlistShift $shift,
        private ?CalendarDate $until,
        private ?FreeText $note,
        private WaitlistStatus $status,
        private ?Uuid $appointmentId,
        private readonly Uuid $createdBy,
        private readonly DateTimeImmutable $createdAt,
        private ?Uuid $closedBy,
        private ?DateTimeImmutable $closedAt,
        private DateTimeImmutable $updatedAt,
    ) {}

    /**
     * @param  WaitlistInput  $input
     * @param  Violations|null  $violations  broken fields the caller already found (patient, professional), thrown with these
     *
     * @throws DomainException VALIDATION_FAILED with every broken field
     */
    public static function add(Uuid $id, Uuid $clinicId, Uuid $patientId, ?Uuid $professionalId, array $input, CalendarDate $today, Uuid $by, DateTimeImmutable $at, ?Violations $violations = null): self
    {
        [$weekdays, $shift, $until, $note] = self::read($input, $today, $violations ?? new Violations);

        return new self($id, $clinicId, $patientId, $professionalId, $weekdays, $shift, $until, $note, WaitlistStatus::Open, null, $by, $at, null, null, $at);
    }

    /**
     * Checks the preferences alone, with the broken fields the caller found.
     *
     * @param  WaitlistInput  $input
     *
     * @throws DomainException VALIDATION_FAILED with every broken field
     */
    public static function assertValid(array $input, CalendarDate $today, Violations $violations): void
    {
        self::read($input, $today, $violations);
    }

    /**
     * @param  list<Weekday>  $weekdays
     */
    public static function restore(
        Uuid $id,
        Uuid $clinicId,
        Uuid $patientId,
        ?Uuid $professionalId,
        array $weekdays,
        WaitlistShift $shift,
        ?CalendarDate $until,
        ?FreeText $note,
        WaitlistStatus $status,
        ?Uuid $appointmentId,
        Uuid $createdBy,
        DateTimeImmutable $createdAt,
        ?Uuid $closedBy,
        ?DateTimeImmutable $closedAt,
        DateTimeImmutable $updatedAt,
        int $version,
    ): self {
        $request = new self($id, $clinicId, $patientId, $professionalId, $weekdays, $shift, $until, $note, $status, $appointmentId, $createdBy, $createdAt, $closedBy, $closedAt, $updatedAt);
        $request->restoreVersion($version);

        return $request;
    }

    /**
     * Changes what the patient asked for, while the request is on the list.
     *
     * @param  WaitlistInput  $input
     *
     * @throws DomainException WAITLIST_REQUEST_CLOSED, or VALIDATION_FAILED with every broken field
     */
    public function edit(?Uuid $professionalId, array $input, CalendarDate $today, DateTimeImmutable $at, ?Violations $violations = null): void
    {
        $this->assertOnList($today);
        [$weekdays, $shift, $until, $note] = self::read($input, $today, $violations ?? new Violations);

        $this->professionalId = $professionalId;
        $this->weekdays = $weekdays;
        $this->shift = $shift;
        $this->until = $until;
        $this->note = $note;
        $this->updatedAt = $at;
    }

    /**
     * The patient was booked from the list (RN-AGE-052).
     *
     * @throws DomainException WAITLIST_REQUEST_CLOSED
     */
    public function fit(Uuid $appointmentId, Uuid $by, CalendarDate $today, DateTimeImmutable $at): void
    {
        $this->assertOnList($today);
        $this->status = WaitlistStatus::Fitted;
        $this->appointmentId = $appointmentId;
        $this->leave($by, $at);
    }

    /**
     * Taken off the list by hand, without a reason (RN-AGE-052, D-066).
     *
     * @throws DomainException WAITLIST_REQUEST_CLOSED
     */
    public function close(Uuid $by, CalendarDate $today, DateTimeImmutable $at): void
    {
        $this->assertOnList($today);
        $this->status = WaitlistStatus::Closed;
        $this->leave($by, $at);
    }

    /** Open and, when it has a last day, not past it (RN-AGE-052). */
    public function isOnList(CalendarDate $today): bool
    {
        return $this->status === WaitlistStatus::Open && ($this->until === null || ! $this->until->isBefore($today));
    }

    /** Open but past its last day: it left the list by itself. */
    public function isExpired(CalendarDate $today): bool
    {
        return $this->status === WaitlistStatus::Open && ! $this->isOnList($today);
    }

    /**
     * The time suits the request (RN-AGE-051): its professional or any, one of
     * its weekdays or any, and its shift.
     */
    public function matches(Uuid $professionalId, AppointmentTime $time): bool
    {
        return ($this->professionalId === null || $this->professionalId->equals($professionalId))
            && ($this->weekdays === [] || in_array($time->date->weekday(), $this->weekdays, true))
            && $this->shift->fits($time);
    }

    public function id(): Uuid
    {
        return $this->id;
    }

    public function clinicId(): Uuid
    {
        return $this->clinicId;
    }

    public function patientId(): Uuid
    {
        return $this->patientId;
    }

    public function professionalId(): ?Uuid
    {
        return $this->professionalId;
    }

    /** @return list<Weekday> */
    public function weekdays(): array
    {
        return $this->weekdays;
    }

    public function shift(): WaitlistShift
    {
        return $this->shift;
    }

    public function until(): ?CalendarDate
    {
        return $this->until;
    }

    public function note(): ?FreeText
    {
        return $this->note;
    }

    public function status(): WaitlistStatus
    {
        return $this->status;
    }

    public function appointmentId(): ?Uuid
    {
        return $this->appointmentId;
    }

    public function createdBy(): Uuid
    {
        return $this->createdBy;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function closedBy(): ?Uuid
    {
        return $this->closedBy;
    }

    public function closedAt(): ?DateTimeImmutable
    {
        return $this->closedAt;
    }

    public function updatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    private function leave(Uuid $by, DateTimeImmutable $at): void
    {
        $this->closedBy = $by;
        $this->closedAt = $at;
        $this->updatedAt = $at;
    }

    private function assertOnList(CalendarDate $today): void
    {
        if (! $this->isOnList($today)) {
            throw DomainException::businessRule('WAITLIST_REQUEST_CLOSED', 'Este pedido já saiu da lista de espera.');
        }
    }

    /**
     * @param  WaitlistInput  $input
     * @return array{list<Weekday>, WaitlistShift, ?CalendarDate, ?FreeText}
     *
     * @throws DomainException VALIDATION_FAILED with every broken field, the given ones included
     */
    private static function read(array $input, CalendarDate $today, Violations $violations): array
    {
        $weekdays = [];
        $given = $input['weekdays'] ?? [];

        foreach (is_array($given) ? array_values($given) : [] as $position => $value) {
            $weekday = is_int($value) || (is_string($value) && ctype_digit($value)) ? Weekday::tryFrom((int) $value) : null;

            if ($weekday === null) {
                $violations->add(new Violation('WEEKDAY_INVALID', 'Escolha um dia da semana.', "weekdays.{$position}"));
            } elseif (! in_array($weekday, $weekdays, true)) {
                $weekdays[] = $weekday;
            }
        }

        usort($weekdays, static fn (Weekday $a, Weekday $b): int => $a->value <=> $b->value);

        $shift = WaitlistShift::tryFrom((string) ($input['shift'] ?? WaitlistShift::Any->value));

        if ($shift === null) {
            $violations->add(new Violation('WAITLIST_SHIFT_INVALID', 'Escolha qualquer horário, manhã ou tarde.', 'shift'));
        }

        $untilInput = $input['until'] ?? null;
        $until = $untilInput === null || $untilInput === ''
            ? null
            : $violations->collect('until', static fn (): CalendarDate => new CalendarDate($untilInput));

        if ($until !== null && $until->isBefore($today)) {
            $violations->add(new Violation('WAITLIST_UNTIL_IN_PAST', 'A data limite é hoje ou uma data futura.', 'until'));
        }

        $note = $violations->collect('note', static fn (): ?FreeText => FreeText::optional($input['note'] ?? null, self::NOTE_MAX_LENGTH));

        $violations->throwIfAny();

        /** @var WaitlistShift $shift */
        return [$weekdays, $shift, $until, $note];
    }
}
