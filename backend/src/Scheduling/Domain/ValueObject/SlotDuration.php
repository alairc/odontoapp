<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Domain\ValueObject;

use OdontoApp\Shared\Domain\Error\DomainException;

/**
 * Length of one slot of an agenda (RN-AGE-002): 15, 30 or 60 minutes, as the
 * grid screen offers (T-158). Starts and ends of the day, of the blocks and of
 * the appointments fall on multiples of it, counted from midnight (RN-AGE-003).
 */
final readonly class SlotDuration
{
    public const int DEFAULT_MINUTES = 30;

    private const array ALLOWED = [15, 30, 60];

    /**
     * @throws DomainException SLOT_DURATION_INVALID
     */
    public function __construct(public int $minutes)
    {
        if (! in_array($minutes, self::ALLOWED, true)) {
            throw DomainException::businessRule('SLOT_DURATION_INVALID', 'A duração do horário é de 15, 30 ou 60 minutos.');
        }
    }

    public function fits(LocalTime $time): bool
    {
        return $time->minutes % $this->minutes === 0;
    }
}
