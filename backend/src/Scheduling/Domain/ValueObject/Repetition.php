<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Domain\ValueObject;

use InvalidArgumentException;
use OdontoApp\Scheduling\Domain\RepetitionInterval;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\Error\Violations;

/**
 * The dates of a repeated booking, starting on the date asked for:
 *
 * - a treatment every week, every 2 or 4 weeks or every month on the same
 *   day, from 2 to 12 times counting the first (RN-AGE-017, D-048);
 * - a commitment every day up to a last day, at most a year after the first
 *   (RN-AGE-012, T-176).
 */
final readonly class Repetition
{
    public const int MAX_TIMES = 12;

    public const int MIN_TIMES = 2;

    /** The last day of a daily repetition is at most this many days after the first. */
    public const int MAX_DAYS_AHEAD = 365;

    private const array TREATMENT_INTERVALS = [
        RepetitionInterval::Weekly,
        RepetitionInterval::EveryTwoWeeks,
        RepetitionInterval::EveryFourWeeks,
        RepetitionInterval::Monthly,
    ];

    private function __construct(
        public RepetitionInterval $interval,
        public int $times,
    ) {
        if ($times < 1) {
            throw new InvalidArgumentException('A repetition has at least one date.');
        }
    }

    /**
     * @throws DomainException VALIDATION_FAILED on repeat.every and repeat.times
     */
    public static function ofTreatment(?string $every, ?int $times): self
    {
        $violations = new Violations;
        $interval = RepetitionInterval::tryFrom((string) $every);

        if ($interval === null || ! in_array($interval, self::TREATMENT_INTERVALS, true)) {
            $violations->add(new Violation('REPEAT_INTERVAL_INVALID', 'Escolha toda semana, a cada 2 ou 4 semanas, ou todo mês.', 'every'));
        }

        if ($times === null || $times < self::MIN_TIMES || $times > self::MAX_TIMES) {
            $violations->add(new Violation('REPEAT_TIMES_INVALID', 'Repita de 2 a 12 vezes, contando a primeira.', 'times'));
        }

        $violations->throwIfAny();

        /** @var RepetitionInterval $interval */
        /** @var int $times */
        return new self($interval, $times);
    }

    /**
     * @throws DomainException VALIDATION_FAILED on repeat.until
     */
    public static function dailyUntil(?string $until, CalendarDate $first): self
    {
        $violations = new Violations;
        $last = $violations->collect('until', static fn (): CalendarDate => new CalendarDate((string) $until));

        if ($last !== null && ! $first->isBefore($last)) {
            $violations->add(new Violation('REPEAT_UNTIL_NOT_AFTER_DATE', 'O último dia vem depois da data do compromisso.', 'until'));
        } elseif ($last !== null && $first->daysUntil($last) > self::MAX_DAYS_AHEAD) {
            $violations->add(new Violation('REPEAT_UNTIL_TOO_FAR', 'Repita por no máximo um ano.', 'until'));
        }

        $violations->throwIfAny();

        /** @var CalendarDate $last */
        return new self(RepetitionInterval::Daily, $first->daysUntil($last) + 1);
    }

    /**
     * Every date, in order, the first included.
     *
     * @return list<Occurrence>
     */
    public function occurrences(CalendarDate $first): array
    {
        $occurrences = [];
        $step = $this->interval->days();

        for ($index = 0; $index < $this->times; $index++) {
            $date = $step === null ? $first->sameDayMonthsLater($index) : $first->addDays($index * $step);
            $month = $date?->month() ?? self::firstOfMonth($first)->sameDayMonthsLater($index)?->month();
            $occurrences[] = new Occurrence($index + 1, $month ?? throw new InvalidArgumentException('Every month has a first day.'), $date);
        }

        return $occurrences;
    }

    private static function firstOfMonth(CalendarDate $date): CalendarDate
    {
        return new CalendarDate($date->month().'-01');
    }
}
