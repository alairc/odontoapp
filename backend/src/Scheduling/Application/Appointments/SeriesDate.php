<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Application\Appointments;

use OdontoApp\Scheduling\Domain\ValueObject\AppointmentTime;
use OdontoApp\Scheduling\Domain\ValueObject\Holiday;
use OdontoApp\Scheduling\Domain\ValueObject\Occurrence;
use OdontoApp\Shared\Domain\Error\Reason;

/**
 * One date of a repeated booking, as the preview shows it (RN-AGE-012,
 * RN-AGE-017, T-177):
 *
 * - free: it will be booked; warnings to confirm and holidays that only warn;
 * - skipped: not booked, with the reasons (conflict, block, outside the hours,
 *   a holiday that closes the agenda, a day the month does not have; for a
 *   commitment, only a day without attendance or a closing holiday);
 * - left_out: the user unchecked it in the preview;
 * - conflict: a commitment's day of attendance that refuses the time; one is
 *   enough for nothing to be booked.
 */
final readonly class SeriesDate
{
    public const string FREE = 'free';

    public const string SKIPPED = 'skipped';

    public const string LEFT_OUT = 'left_out';

    public const string CONFLICT = 'conflict';

    /**
     * @param  list<Reason>  $reasons
     * @param  list<Reason>  $warnings
     * @param  list<Holiday>  $holidays
     */
    public function __construct(
        public Occurrence $occurrence,
        public string $status,
        public ?AppointmentTime $time,
        public array $reasons = [],
        public array $warnings = [],
        public array $holidays = [],
    ) {}

    /**
     * @return array{position: int, date: string|null, month: string, status: string, reasons: list<array<string, string>>, warnings: list<array<string, string>>, holidays: list<array{name: string, source: string}>}
     */
    public function toArray(): array
    {
        return [
            'position' => $this->occurrence->position,
            'date' => $this->occurrence->date?->value,
            'month' => $this->occurrence->month,
            'status' => $this->status,
            'reasons' => array_map(static fn (Reason $reason): array => $reason->toArray(), $this->reasons),
            'warnings' => array_map(static fn (Reason $warning): array => $warning->toArray(), $this->warnings),
            'holidays' => array_map(static fn (Holiday $holiday): array => ['name' => $holiday->name, 'source' => $holiday->source], $this->holidays),
        ];
    }
}
