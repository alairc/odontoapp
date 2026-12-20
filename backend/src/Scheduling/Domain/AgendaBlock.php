<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Domain;

use DateTimeImmutable;
use OdontoApp\Scheduling\Domain\ValueObject\AppointmentTime;
use OdontoApp\Scheduling\Domain\ValueObject\CalendarDate;
use OdontoApp\Scheduling\Domain\ValueObject\LocalTime;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\ValueObject\FreeText;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * A one-off block of a professional's agenda (RN-AGE-022): from one day to
 * another, the same hours on each day, or the whole day when no hours are
 * given, with an optional reason ("Congresso"). It refuses appointments
 * (RN-AGE-020) but never touches those already booked (RN-AGE-023).
 */
final readonly class AgendaBlock
{
    public const int MAX_DAYS = 366;

    public const int REASON_MAX_LENGTH = 300;

    private function __construct(
        public Uuid $id,
        public Uuid $clinicId,
        public Uuid $professionalId,
        public CalendarDate $from,
        public CalendarDate $to,
        public ?LocalTime $start,
        public ?LocalTime $end,
        public ?FreeText $reason,
        public Uuid $createdBy,
        public DateTimeImmutable $createdAt,
    ) {}

    /**
     * @param  array{from?: string|null, to?: string|null, start?: string|null, end?: string|null, reason?: string|null}  $input
     *
     * @throws DomainException VALIDATION_FAILED with every broken field
     */
    public static function create(Uuid $id, Uuid $clinicId, Uuid $professionalId, array $input, CalendarDate $today, Uuid $createdBy, DateTimeImmutable $createdAt): self
    {
        $violations = new Violations;
        $from = $violations->collect('from', static fn (): CalendarDate => new CalendarDate((string) ($input['from'] ?? '')));
        $to = ($input['to'] ?? null) === null || $input['to'] === ''
            ? $from
            : $violations->collect('to', static fn (): CalendarDate => new CalendarDate((string) $input['to']));
        $hasStart = ($input['start'] ?? null) !== null && $input['start'] !== '';
        $hasEnd = ($input['end'] ?? null) !== null && $input['end'] !== '';
        $start = $hasStart ? $violations->collect('start', static fn (): LocalTime => new LocalTime((string) $input['start'])) : null;
        $end = $hasEnd ? $violations->collect('end', static fn (): LocalTime => new LocalTime((string) $input['end'])) : null;
        $reason = $violations->collect('reason', static fn (): ?FreeText => FreeText::optional($input['reason'] ?? null, self::REASON_MAX_LENGTH));

        if ($hasStart !== $hasEnd) {
            $violations->add(new Violation('BLOCK_HOURS_INCOMPLETE', 'Informe o início e o fim do bloqueio, ou nenhum dos dois para o dia inteiro.', $hasStart ? 'end' : 'start'));
        } elseif ($start !== null && $end !== null && ! $start->isBefore($end)) {
            $violations->add(new Violation('BLOCK_END_BEFORE_START', 'O fim do bloqueio vem depois do início.', 'end'));
        }

        if ($from !== null && $to !== null) {
            if ($to->isBefore($from)) {
                $violations->add(new Violation('BLOCK_DATES_INVERTED', 'A data final vem depois da inicial.', 'to'));
            } elseif ($from->daysUntil($to) >= self::MAX_DAYS) {
                $violations->add(new Violation('BLOCK_TOO_LONG', 'Um bloqueio dura no máximo '.self::MAX_DAYS.' dias.', 'to'));
            }

            if ($from->isBefore($today)) {
                $violations->add(new Violation('BLOCK_IN_PAST', 'O bloqueio começa hoje ou numa data futura.', 'from'));
            }
        }

        $violations->throwIfAny();

        /** @var CalendarDate $from */
        /** @var CalendarDate $to */
        return new self($id, $clinicId, $professionalId, $from, $to, $start, $end, $reason, $createdBy, $createdAt);
    }

    /** Rebuilds a stored block (repository only). */
    public static function restore(Uuid $id, Uuid $clinicId, Uuid $professionalId, CalendarDate $from, CalendarDate $to, ?LocalTime $start, ?LocalTime $end, ?FreeText $reason, Uuid $createdBy, DateTimeImmutable $createdAt): self
    {
        return new self($id, $clinicId, $professionalId, $from, $to, $start, $end, $reason, $createdBy, $createdAt);
    }

    public function isAllDay(): bool
    {
        return $this->start === null;
    }

    /** The block shares some time with the appointment: its day is in the range and the hours meet (RN-AGE-004). */
    /** The block is in force on the day, from its first to its last date. */
    public function includes(CalendarDate $date): bool
    {
        return ! $date->isBefore($this->from) && ! $this->to->isBefore($date);
    }

    public function covers(AppointmentTime $time): bool
    {
        if (! $this->includes($time->date)) {
            return false;
        }

        return $this->start === null || $this->end === null || $time->overlaps($this->start, $this->end->minutes - $this->start->minutes);
    }
}
