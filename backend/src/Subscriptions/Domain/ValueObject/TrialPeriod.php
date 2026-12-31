<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Domain\ValueObject;

use DateTimeImmutable;
use DateTimeZone;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;

/**
 * The free trial (RN-ASS-040): 60 days after the approval, the last one
 * included (approved on 01/03, it ends on 30/04, CA-ASS-002). Days of the
 * calendar of the clinic, kept as midnight UTC so no time zone can shift them.
 */
final readonly class TrialPeriod
{
    public const int DAYS = 60;

    /** RN-ASS-042: days left at each e-mail. */
    public const int FIRST_NOTICE = 10;

    public const int LAST_NOTICE = 3;

    public DateTimeImmutable $endsOn;

    private function __construct(DateTimeImmutable $endsOn)
    {
        $this->endsOn = self::day($endsOn);
    }

    /** @param  DateTimeImmutable  $approvedOn  the approval, in the time zone of the clinic */
    public static function of(DateTimeImmutable $approvedOn): self
    {
        return new self(self::day($approvedOn)->modify('+'.self::DAYS.' days'));
    }

    public static function endingOn(DateTimeImmutable $day): self
    {
        return new self($day);
    }

    public function includes(DateTimeImmutable $today): bool
    {
        return self::day($today) <= $this->endsOn;
    }

    public function dayAfter(): DateTimeImmutable
    {
        return $this->endsOn->modify('+1 day');
    }

    /** The e-mail due with these days left, FIRST_NOTICE or LAST_NOTICE; null when it is early. */
    public static function noticeFor(int $daysLeft): ?int
    {
        return match (true) {
            $daysLeft <= self::LAST_NOTICE => self::LAST_NOTICE,
            $daysLeft <= self::FIRST_NOTICE => self::FIRST_NOTICE,
            default => null,
        };
    }

    /**
     * RN-ASS-043: a later last day.
     *
     * @throws DomainException TRIAL_END_NOT_LATER
     */
    public function extendedTo(DateTimeImmutable $day): self
    {
        $extended = new self($day);

        if ($extended->endsOn <= $this->endsOn) {
            $message = 'A nova data precisa ser depois de '.$this->endsOn->format('d/m/Y').'.';

            throw DomainException::businessRule('TRIAL_END_NOT_LATER', $message, new Violation('TRIAL_END_NOT_LATER', $message, 'trial_ends_on'));
        }

        return $extended;
    }

    /** The calendar day an instant shows, whatever its time zone. */
    public static function day(DateTimeImmutable $instant): DateTimeImmutable
    {
        return new DateTimeImmutable($instant->format('Y-m-d'), new DateTimeZone('UTC'));
    }
}
