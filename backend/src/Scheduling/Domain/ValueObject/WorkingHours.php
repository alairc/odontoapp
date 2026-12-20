<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Domain\ValueObject;

use OdontoApp\Scheduling\Domain\Weekday;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Reason;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\Error\Violations;

/**
 * The grid of one agenda (RN-AGE-002, RN-AGE-006, RN-AGE-021): the length of
 * the slot, the days of attendance, each with its own hours, and the slots
 * closed every week (lunch, for instance). Every time falls on a multiple of the
 * slot, counted from midnight (RN-AGE-003); a weekly block lies inside the hours
 * of its day.
 *
 * @phpstan-type WorkingHoursInput array{
 *     slot_minutes?: int|null,
 *     days?: list<array{weekday?: int|null, start?: string|null, end?: string|null}>,
 *     weekly_blocks?: list<array{weekday?: int|null, start?: string|null}>,
 * }
 */
final readonly class WorkingHours
{
    public const string OUTSIDE_WORKING_HOURS = 'OUTSIDE_WORKING_HOURS';

    public const string SLOT_BLOCKED = 'SLOT_BLOCKED';

    /**
     * @param  array<int, WorkingDay>  $days  by weekday number, in order
     * @param  list<WeeklyBlock>  $weeklyBlocks  in order of weekday and time, without repeats
     */
    private function __construct(
        public SlotDuration $slot,
        private array $days,
        private array $weeklyBlocks,
    ) {}

    /** Monday to Friday, 08:00 to 19:00, in slots of 30 minutes, nothing blocked (RN-AGE-002). */
    public static function defaults(): self
    {
        $days = [];

        foreach ([Weekday::Monday, Weekday::Tuesday, Weekday::Wednesday, Weekday::Thursday, Weekday::Friday] as $weekday) {
            $days[$weekday->value] = new WorkingDay($weekday, new LocalTime('08:00'), new LocalTime('19:00'));
        }

        return new self(new SlotDuration(SlotDuration::DEFAULT_MINUTES), $days, []);
    }

    /**
     * @param  WorkingHoursInput  $input
     *
     * @throws DomainException VALIDATION_FAILED with every broken field
     */
    public static function fromInput(array $input): self
    {
        $violations = new Violations;
        $slot = $violations->collect('slot_minutes', static fn (): SlotDuration => new SlotDuration((int) ($input['slot_minutes'] ?? 0)));
        $days = self::parseDays($input['days'] ?? [], $slot, $violations);
        $blocks = self::parseBlocks($input['weekly_blocks'] ?? [], $slot, $days, $violations);

        $violations->throwIfAny();

        /** @var SlotDuration $slot */
        return new self($slot, $days, $blocks);
    }

    /**
     * @return list<WorkingDay>
     */
    public function days(): array
    {
        return array_values($this->days);
    }

    public function day(Weekday $weekday): ?WorkingDay
    {
        return $this->days[$weekday->value] ?? null;
    }

    /**
     * @return list<WeeklyBlock>
     */
    public function weeklyBlocks(): array
    {
        return $this->weeklyBlocks;
    }

    /**
     * The slots closed every week on the day, consecutive ones joined into one
     * range: 12:00 and 12:30 in a grid of 30 minutes make 12:00–13:00 (RN-AGE-044).
     *
     * @return list<array{0: LocalTime, 1: LocalTime}> start and end of each range
     */
    public function weeklyBlockRanges(Weekday $weekday): array
    {
        $starts = array_map(
            static fn (WeeklyBlock $block): int => $block->start->minutes,
            array_values(array_filter($this->weeklyBlocks, static fn (WeeklyBlock $block): bool => $block->weekday === $weekday)),
        );
        sort($starts);
        /** @var list<array{int, int}> $ranges */
        $ranges = [];

        foreach ($starts as $start) {
            $last = count($ranges) - 1;

            if ($last >= 0 && $ranges[$last][1] === $start) {
                $ranges[$last] = [$ranges[$last][0], $start + $this->slot->minutes];
            } else {
                $ranges[] = [$start, $start + $this->slot->minutes];
            }
        }

        return array_values(array_map(static fn (array $range): array => [LocalTime::ofMinutes($range[0]), LocalTime::ofMinutes($range[1])], $ranges));
    }

    /**
     * An appointment starts and ends on the slots of the grid (RN-AGE-003).
     *
     * @return list<Violation> TIME_OFF_SLOT on start and on end
     */
    public function offSlotViolations(AppointmentTime $time): array
    {
        $violations = [];

        foreach (['start' => $time->start, 'end' => $time->end] as $field => $value) {
            if (! $this->slot->fits($value)) {
                $violations[] = new Violation('TIME_OFF_SLOT', "O horário cai em múltiplos de {$this->slot->minutes} minutos.", $field);
            }
        }

        return $violations;
    }

    /**
     * Why the grid does not take an appointment at this time, all at once: the
     * day is not a day of attendance or the time leaves its hours (RN-AGE-006),
     * or it covers slots closed every week (RN-AGE-020, RN-AGE-021).
     *
     * @return list<Reason> OUTSIDE_WORKING_HOURS, then SLOT_BLOCKED for each block it covers
     */
    public function refusals(AppointmentTime $time): array
    {
        $refusals = [];
        $day = $this->day($time->date->weekday());

        if ($day === null || ! $day->covers($time->start, $time->minutes())) {
            $refusals[] = new Reason(self::OUTSIDE_WORKING_HOURS, 'Este horário fica fora do expediente do profissional.', [
                'date' => $time->date->value,
                'start' => $time->start->value(),
                'end' => $time->end->value(),
            ]);
        }

        foreach ($this->weeklyBlocks as $block) {
            if ($block->weekday === $time->date->weekday() && $time->overlaps($block->start, $this->slot->minutes)) {
                $end = $block->start->minutes + $this->slot->minutes;
                $refusals[] = new Reason(self::SLOT_BLOCKED, 'Este horário está bloqueado na agenda.', [
                    'date' => $time->date->value,
                    'start' => $block->start->value(),
                    'end' => sprintf('%02d:%02d', intdiv($end, 60), $end % 60),
                ]);
            }
        }

        return $refusals;
    }

    /**
     * @param  list<array{weekday?: int|null, start?: string|null, end?: string|null}>  $input
     * @return array<int, WorkingDay>
     */
    private static function parseDays(array $input, ?SlotDuration $slot, Violations $violations): array
    {
        if ($input === []) {
            $violations->add(new Violation('WORKING_DAYS_REQUIRED', 'Escolha ao menos um dia de atendimento.', 'days'));

            return [];
        }

        $days = [];

        foreach ($input as $index => $day) {
            $field = "days.{$index}";
            $weekday = self::weekday($day['weekday'] ?? null, "{$field}.weekday", $violations);
            $start = self::time($day['start'] ?? null, "{$field}.start", $slot, $violations);
            $end = self::time($day['end'] ?? null, "{$field}.end", $slot, $violations);

            if ($weekday !== null && isset($days[$weekday->value])) {
                $violations->add(new Violation('WEEKDAY_DUPLICATED', 'Este dia já está na grade.', "{$field}.weekday"));

                continue;
            }

            if ($start !== null && $end !== null && ! $start->isBefore($end)) {
                $violations->add(new Violation('WORKING_DAY_END_BEFORE_START', 'O fim do expediente vem depois do início.', "{$field}.end"));

                continue;
            }

            if ($weekday !== null && $start !== null && $end !== null) {
                $days[$weekday->value] = new WorkingDay($weekday, $start, $end);
            }
        }

        ksort($days);

        return $days;
    }

    /**
     * @param  list<array{weekday?: int|null, start?: string|null}>  $input
     * @param  array<int, WorkingDay>  $days
     * @return list<WeeklyBlock>
     */
    private static function parseBlocks(array $input, ?SlotDuration $slot, array $days, Violations $violations): array
    {
        $blocks = [];

        foreach ($input as $index => $block) {
            $field = "weekly_blocks.{$index}";
            $weekday = self::weekday($block['weekday'] ?? null, "{$field}.weekday", $violations);
            $start = self::time($block['start'] ?? null, "{$field}.start", $slot, $violations);

            if ($weekday === null || $start === null || $slot === null) {
                continue;
            }

            $day = $days[$weekday->value] ?? null;

            if ($day === null || ! $day->covers($start, $slot->minutes)) {
                $violations->add(new Violation('BLOCK_OUTSIDE_WORKING_HOURS', 'O bloqueio fica dentro do expediente do dia.', "{$field}.start"));

                continue;
            }

            $weekly = new WeeklyBlock($weekday, $start);
            $blocks[$weekly->key()] = $weekly;
        }

        usort($blocks, static fn (WeeklyBlock $a, WeeklyBlock $b): int => [$a->weekday->value, $a->start->minutes] <=> [$b->weekday->value, $b->start->minutes]);

        return $blocks;
    }

    private static function weekday(?int $value, string $field, Violations $violations): ?Weekday
    {
        $weekday = $value === null ? null : Weekday::tryFrom($value);

        if ($weekday === null) {
            $violations->add(new Violation('WEEKDAY_INVALID', 'Escolha um dia da semana.', $field));
        }

        return $weekday;
    }

    /** The time when it is valid and, once the slot is known, on a multiple of it; null otherwise, with its violation. */
    private static function time(?string $value, string $field, ?SlotDuration $slot, Violations $violations): ?LocalTime
    {
        $time = $violations->collect($field, static fn (): LocalTime => new LocalTime((string) $value));

        if ($time !== null && $slot !== null && ! $slot->fits($time)) {
            $violations->add(new Violation('TIME_OFF_SLOT', "O horário cai em múltiplos de {$slot->minutes} minutos.", $field));

            return null;
        }

        return $time;
    }
}
