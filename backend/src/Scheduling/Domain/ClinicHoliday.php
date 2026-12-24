<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Domain;

use DateTimeImmutable;
use OdontoApp\Scheduling\Domain\ValueObject\AppointmentTime;
use OdontoApp\Scheduling\Domain\ValueObject\CalendarDate;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\ValueObject\FreeText;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * A holiday of the clinic's own (RN-AGE-040, D-061): one day or a few in a
 * row ("Recesso de fim de ano"), for every agenda of the clinic, that either
 * blocks the agenda or only shows its name. A blocking holiday refuses new
 * appointments on its days but never touches those already booked, as a
 * one-off block (RN-AGE-023).
 */
final readonly class ClinicHoliday
{
    public const string HOLIDAY_BLOCKED = 'HOLIDAY_BLOCKED';

    public const int MAX_DAYS = 366;

    public const int NAME_MAX_LENGTH = 80;

    private function __construct(
        public Uuid $id,
        public Uuid $clinicId,
        public CalendarDate $from,
        public CalendarDate $to,
        public FreeText $name,
        public bool $blocksAgenda,
        public Uuid $createdBy,
        public DateTimeImmutable $createdAt,
    ) {}

    /**
     * @param  array{from?: string|null, to?: string|null, name?: string|null, blocks_agenda?: bool|null}  $input
     *
     * @throws DomainException VALIDATION_FAILED with every broken field
     */
    public static function create(Uuid $id, Uuid $clinicId, array $input, CalendarDate $today, Uuid $createdBy, DateTimeImmutable $createdAt): self
    {
        $violations = new Violations;
        $from = $violations->collect('from', static fn (): CalendarDate => new CalendarDate((string) ($input['from'] ?? '')));
        $to = ($input['to'] ?? null) === null || $input['to'] === ''
            ? $from
            : $violations->collect('to', static fn (): CalendarDate => new CalendarDate((string) $input['to']));
        $name = $violations->collect('name', static fn (): FreeText => new FreeText((string) ($input['name'] ?? ''), self::NAME_MAX_LENGTH));

        if ($from !== null && $to !== null) {
            if ($to->isBefore($from)) {
                $violations->add(new Violation('HOLIDAY_DATES_INVERTED', 'A data final vem depois da inicial.', 'to'));
            } elseif ($from->daysUntil($to) >= self::MAX_DAYS) {
                $violations->add(new Violation('HOLIDAY_TOO_LONG', 'Um feriado dura no máximo '.self::MAX_DAYS.' dias.', 'to'));
            }

            if ($from->isBefore($today)) {
                $violations->add(new Violation('HOLIDAY_IN_PAST', 'O feriado começa hoje ou numa data futura.', 'from'));
            }
        }

        $violations->throwIfAny();

        /** @var CalendarDate $from */
        /** @var CalendarDate $to */
        /** @var FreeText $name */
        return new self($id, $clinicId, $from, $to, $name, ($input['blocks_agenda'] ?? false) === true, $createdBy, $createdAt);
    }

    /** Rebuilds a stored holiday (repository only). */
    public static function restore(Uuid $id, Uuid $clinicId, CalendarDate $from, CalendarDate $to, FreeText $name, bool $blocksAgenda, Uuid $createdBy, DateTimeImmutable $createdAt): self
    {
        return new self($id, $clinicId, $from, $to, $name, $blocksAgenda, $createdBy, $createdAt);
    }

    public function includes(CalendarDate $date): bool
    {
        return ! $date->isBefore($this->from) && ! $this->to->isBefore($date);
    }

    /** The holiday blocks the agenda on the appointment's day. */
    public function blocks(AppointmentTime $time): bool
    {
        return $this->blocksAgenda && $this->includes($time->date);
    }
}
